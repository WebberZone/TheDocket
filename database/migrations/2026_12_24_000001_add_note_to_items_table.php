<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * A note per link, what the highlight sync remembers about it, and the
     * notes on links and highlights in the search index. Triggers keep
     * highlight_notes, a copy the index can read, in step with the highlights.
     *
     * @since 0.23.0
     */
    public function up(): void
    {
        // All or nothing, so an interrupted upgrade can be run again.
        DB::transaction(function (): void {
            Schema::table('items', function (Blueprint $table): void {
                $table->text('note')->nullable();
                $table->text('highlight_notes')->nullable();
                $table->string('readwise_note_hash', 64)->nullable();
                $table->string('notion_note_hash', 64)->nullable();
                $table->string('notion_note_block_id', 64)->nullable();
            });

            $copy = fn (string $id): string => "UPDATE items SET highlight_notes = (SELECT group_concat(note, char(10)) FROM highlights WHERE item_id = {$id}) WHERE id = {$id}";

            DB::statement($copy('items.id').' AND EXISTS (SELECT 1 FROM highlights WHERE item_id = items.id AND note IS NOT NULL)');
            DB::statement("CREATE TRIGGER highlights_note_after_insert AFTER INSERT ON highlights WHEN new.note IS NOT NULL BEGIN {$copy('new.item_id')}; END");
            DB::statement("CREATE TRIGGER highlights_note_after_update AFTER UPDATE OF note ON highlights BEGIN {$copy('new.item_id')}; END");
            DB::statement("CREATE TRIGGER highlights_note_after_delete AFTER DELETE ON highlights WHEN old.note IS NOT NULL BEGIN {$copy('old.item_id')}; END");

            $this->index(['title', 'site_name', 'content_text', 'note', 'highlight_notes']);
        });
    }

    /**
     * @since 0.23.0
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            // SQLite will not drop a column a trigger still names.
            DB::statement('DROP TRIGGER IF EXISTS highlights_note_after_insert');
            DB::statement('DROP TRIGGER IF EXISTS highlights_note_after_update');
            DB::statement('DROP TRIGGER IF EXISTS highlights_note_after_delete');
            $this->index(['title', 'site_name', 'content_text']);

            Schema::table('items', function (Blueprint $table): void {
                $table->dropColumn(['note', 'highlight_notes', 'readwise_note_hash', 'notion_note_hash', 'notion_note_block_id']);
            });
        });
    }

    /**
     * Rebuild the external-content FTS5 table and its triggers over these columns.
     *
     * @since 0.23.0
     *
     * @param  list<string>  $columns
     */
    private function index(array $columns): void
    {
        $names = implode(', ', $columns);
        $new = implode(', ', array_map(fn (string $column): string => 'new.'.$column, $columns));
        $old = implode(', ', array_map(fn (string $column): string => 'old.'.$column, $columns));
        $insert = "INSERT INTO items_fts (rowid, {$names}) VALUES (new.id, {$new});";
        $delete = "INSERT INTO items_fts (items_fts, rowid, {$names}) VALUES ('delete', old.id, {$old});";

        DB::statement('DROP TRIGGER IF EXISTS items_fts_after_update');
        DB::statement('DROP TRIGGER IF EXISTS items_fts_after_delete');
        DB::statement('DROP TRIGGER IF EXISTS items_fts_after_insert');
        DB::statement('DROP TABLE IF EXISTS items_fts');

        DB::statement("CREATE VIRTUAL TABLE items_fts USING fts5({$names}, content='items', content_rowid='id', tokenize='unicode61 remove_diacritics 2')");
        DB::statement("CREATE TRIGGER items_fts_after_insert AFTER INSERT ON items BEGIN {$insert} END");
        DB::statement("CREATE TRIGGER items_fts_after_delete AFTER DELETE ON items BEGIN {$delete} END");
        DB::statement("CREATE TRIGGER items_fts_after_update AFTER UPDATE OF {$names} ON items BEGIN {$delete} {$insert} END");
        DB::statement("INSERT INTO items_fts (items_fts) VALUES ('rebuild')");
    }
};
