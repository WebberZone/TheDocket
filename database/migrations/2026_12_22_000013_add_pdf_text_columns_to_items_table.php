<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            // The stored file, the file whose text was last read, and why there is none.
            $table->string('pdf_hash', 64)->nullable();
            $table->string('pdf_text_hash', 64)->nullable();
            $table->string('pdf_text_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['pdf_hash', 'pdf_text_hash', 'pdf_text_note']);
        });
    }
};
