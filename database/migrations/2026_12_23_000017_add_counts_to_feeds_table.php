<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->unsignedInteger('saved')->default(0);
            // Entries left out because a feed limit was reached.
            $table->unsignedInteger('skipped')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table) {
            $table->dropColumn(['saved', 'skipped']);
        });
    }
};
