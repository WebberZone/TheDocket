<?php

namespace App\Http\Controllers;

use App\Services\Export\PdfExports;
use App\Services\Export\PdfZipBuilder;
use App\Services\ItemImageManager;
use App\Services\MediaOptimizationBatch;
use App\Services\ThumbnailService;
use App\Services\WebpEncoder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MediaController extends Controller
{
    public function __invoke(Request $request, ThumbnailService $thumbnails, MediaOptimizationBatch $batch, WebpEncoder $encoder, PdfExports $pdfExports): View|RedirectResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', 'in:featured,inline,screenshot,unused'],
            'view' => ['nullable', 'in:grid,list'],
            'sort' => ['nullable', 'in:newest,oldest,largest'],
        ]);

        // Images of links in the Trash are kept but not listed.
        $totals = DB::table('media_images')
            ->whereNotIn('item_id', DB::table('items')->whereNotNull('deleted_at')->select('id'))
            ->selectRaw('count(*) as images, sum(bytes) as bytes, sum(thumbnail_bytes) as thumbnails')
            ->first();

        $query = DB::table('media_images as m')
            ->join('items as i', 'i.id', '=', 'm.item_id')
            ->whereNull('i.deleted_at')
            ->select('m.*')
            ->selectRaw("coalesce(nullif(i.title, ''), i.url) as title");

        $q = trim($request->string('q')->toString());
        if ($q !== '') {
            $query->whereRaw("instr(lower(coalesce(nullif(i.title, ''), i.url)), lower(?)) > 0", [$q]);
        }

        $role = $request->query('role');
        if ($role === 'unused') {
            $query->where(['m.is_featured' => false, 'm.is_inline' => false, 'm.is_screenshot' => false]);
        } elseif ($role) {
            $query->where('m.is_'.$role, true);
        }

        $sort = $request->query('sort');
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $images = $query->orderBy($sort === 'largest' ? 'm.bytes' : 'm.saved_at', $direction)
            ->orderBy('m.id', $direction)
            ->paginate(24, total: $q === '' && ! $role ? (int) $totals->images : null)
            ->withQueryString();

        if ($images->currentPage() > $images->lastPage()) {
            return redirect($images->url($images->lastPage()));
        }

        foreach ($images as $image) {
            $image->roles = ItemImageManager::roles($image);
            $image->original = route('items.image', [$image->item_id, $image->filename], false);
            $image->preview = $image->thumbnail_bytes > 0
                ? $thumbnails->previewUrl($image->item_id, $image->filename, true)
                : $image->original;
        }

        $pdfs = null;

        if ($pdfExports->enabled()) {
            $pdfExports->purge();
            $pdfExports->resume();
            $kept = PdfZipBuilder::items()->toBase()->selectRaw('count(*) as files, coalesce(sum(pdf_bytes), 0) as bytes')->first();
            $pdfs = [
                'count' => (int) $kept->files,
                'bytes' => (int) $kept->bytes,
                'export' => $pdfExports->current(),
                'ready' => $pdfExports->file() !== null,
                'progress' => $pdfExports->progress(),
                'needsPage' => ! $pdfExports->hasWorker(),
            ];
        }

        return view('media.index', [
            'pdfs' => $pdfs,
            'images' => $images,
            'optimization' => $batch->status(),
            'canOptimize' => $encoder->available(),
            'totalImages' => (int) $totals->images,
            'totalBytes' => (int) $totals->bytes,
            'thumbnailBytes' => (int) $totals->thumbnails,
        ]);
    }
}
