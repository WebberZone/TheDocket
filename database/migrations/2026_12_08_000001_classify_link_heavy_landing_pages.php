<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    public function up(): void
    {
        DB::table('items')
            ->where('fetch_status', 'failed')
            ->where('fetch_error', 'like', 'This page looks like a link-heavy landing page.%')
            ->update([
                'fetch_status' => 'no_article',
                'fetch_error' => null,
            ]);
    }

    public function down(): void
    {
        DB::table('items')
            ->where('fetch_status', 'no_article')
            ->update([
                'fetch_status' => 'failed',
                'fetch_error' => 'This page looks like a link-heavy landing page. Docket could not find an article to save; open the original link instead.',
            ]);
    }
};
