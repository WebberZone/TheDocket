<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use App\Support\SaveBookmarklet;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaptureController extends Controller
{
    public function __invoke(): View
    {
        return view('capture.index', [
            'bookmarklet' => SaveBookmarklet::make(route('save.bookmarklet')),
            'shortcut' => $this->shortcutName(),
        ]);
    }

    public function download(): StreamedResponse
    {
        $path = resource_path('downloads/Share to Docket.shortcut');
        abort_unless(is_file($path), 404);

        return response()->streamDownload(
            static function () use ($path): void {
                readfile($path);
            },
            $this->shortcutName().'.shortcut',
            ['Content-Type' => 'application/octet-stream'],
        );
    }

    /**
     * iOS names an imported shortcut after its file, so the file carries the
     * install's name.
     *
     * @since 0.27.1
     */
    private function shortcutName(): string
    {
        return 'Share to '.Str::squish((string) preg_replace('#[<>:"/\\\\|?*%]+#', ' ', Branding::name()));
    }
}
