<?php

use App\Services\Trash;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a link moves it to the Trash rather than removing the row.
 *
 * @since 0.22.0
 */
return new class() extends Migration
{
    /**
     * @since 0.22.0
     */
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->softDeletes()->index();
        });
    }

    /**
     * @since 0.22.0
     */
    public function down(): void
    {
        // Without the column trashed items would reappear, so remove them,
        // one model at a time so their stored images go too.
        app(Trash::class)->empty();

        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
            $table->dropSoftDeletes();
        });
    }
};
