<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('highlights', function (Blueprint $table) {
            // What was last sent to each service, so only changes are sent again.
            $table->string('readwise_hash', 64)->nullable();
            $table->string('notion_hash', 64)->nullable();
            $table->string('notion_block_id', 64)->nullable();
        });
        Schema::table('items', function (Blueprint $table) {
            $table->string('notion_page_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('highlights', function (Blueprint $table) {
            $table->dropColumn(['readwise_hash', 'notion_hash', 'notion_block_id']);
        });
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('notion_page_id');
        });
    }
};
