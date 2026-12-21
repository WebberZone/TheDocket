<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->timestamp('page_copy_at')->nullable();
            $table->unsignedBigInteger('page_copy_bytes')->default(0);
            $table->string('page_copy_error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['page_copy_at', 'page_copy_bytes', 'page_copy_error']);
        });
    }
};
