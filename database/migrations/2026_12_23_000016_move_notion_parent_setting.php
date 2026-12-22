<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Notion parent page moves from the sync row to the row its card reads.
 *
 * @since 0.23.0
 */
return new class() extends Migration
{
    /**
     * @since 0.23.0
     */
    public function up(): void
    {
        $sync = json_decode((string) DB::table('settings')->where('key', 'sync')->value('value'), true);
        $parent = $sync['notion_parent'] ?? null;

        if (is_string($parent) && $parent !== '') {
            DB::table('settings')->updateOrInsert(['key' => 'sync.notion_parent'], ['value' => json_encode($parent), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
};
