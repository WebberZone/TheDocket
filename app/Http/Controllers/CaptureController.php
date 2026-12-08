<?php

namespace App\Http\Controllers;

use App\Support\SaveBookmarklet;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaptureController extends Controller
{
    public function __invoke(): View
    {
        return view('capture.index', [
            'bookmarklet' => SaveBookmarklet::make(route('save.bookmarklet')),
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
            'Share to Docket.shortcut',
            ['Content-Type' => 'application/octet-stream'],
        );
    }
}
