<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    public function up(): void
    {
        DB::table('items')->whereNotNull('content_html')->orderBy('id')->chunkById(100, function ($items): void {
            foreach ($items as $item) {
                $content = preg_replace(
                    '#(/items/\d+/images/[a-f0-9]{40}(?:[a-f0-9]{24})?\.(?:jpg|png|gif|webp|avif))(?!/view)#',
                    '$1/view',
                    (string) $item->content_html
                );

                if ($content !== $item->content_html) {
                    DB::table('items')->where('id', $item->id)->update(['content_html' => $content]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('items')->whereNotNull('content_html')->orderBy('id')->chunkById(100, function ($items): void {
            foreach ($items as $item) {
                $content = preg_replace('#(/items/\d+/images/[a-f0-9]{40}(?:[a-f0-9]{24})?\.(?:jpg|png|gif|webp|avif))/view#', '$1', (string) $item->content_html);

                if ($content !== $item->content_html) {
                    DB::table('items')->where('id', $item->id)->update(['content_html' => $content]);
                }
            }
        });
    }
};
