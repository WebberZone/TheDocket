<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('reading_lists', function (Blueprint $table) {
            // Null means the list is private.
            $table->string('share_token', 40)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('reading_lists', function (Blueprint $table) {
            $table->dropUnique(['share_token']);
            $table->dropColumn('share_token');
        });
    }
};
