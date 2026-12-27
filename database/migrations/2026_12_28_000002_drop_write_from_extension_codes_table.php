<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Writing is now decided by the assistants.write setting alone.
 *
 * @since 0.26.0
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('extension_codes', function (Blueprint $table): void {
            $table->dropColumn('write');
        });
    }

    public function down(): void
    {
        Schema::table('extension_codes', function (Blueprint $table): void {
            $table->boolean('write')->default(false);
        });
    }
};
