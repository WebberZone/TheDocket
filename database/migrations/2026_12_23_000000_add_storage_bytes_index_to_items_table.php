<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        // Summing stored bytes would otherwise read past every article's text.
        Schema::table('items', function (Blueprint $table) {
            $table->index(['page_copy_bytes', 'pdf_bytes']);
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['page_copy_bytes', 'pdf_bytes']);
        });
    }
};
