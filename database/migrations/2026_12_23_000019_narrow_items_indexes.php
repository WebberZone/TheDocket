<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index only trashed links for the Trash, and only kept links for the lists.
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
        // SQLite preferred an index of every link's empty deleted_at to better ones, and read every article.
        DB::statement('drop index if exists items_deleted_at_index');
        DB::statement('create index items_deleted_at_index on items (deleted_at) where deleted_at is not null');
        DB::statement('drop index if exists items_status_added_at_index');
        DB::statement('create index items_status_added_at_index on items (status, added_at) where deleted_at is null');
        DB::statement('create index items_last_read_at_index on items (last_read_at) where deleted_at is null');
    }

    /**
     * @since 0.23.0
     */
    public function down(): void
    {
        DB::statement('drop index if exists items_last_read_at_index');
        DB::statement('drop index if exists items_status_added_at_index');
        DB::statement('create index items_status_added_at_index on items (status, added_at)');
        DB::statement('drop index if exists items_deleted_at_index');
        DB::statement('create index items_deleted_at_index on items (deleted_at)');
    }
};
