<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            // Generated text, with a hash of the article it was made from.
            $table->text('ai_summary')->nullable();
            $table->string('ai_summary_hash', 64)->nullable();
            $table->json('ai_tags')->nullable();
            $table->string('ai_tags_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['ai_summary', 'ai_summary_hash', 'ai_tags', 'ai_tags_hash']);
        });
    }
};
