<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('item_reading_list', function (Blueprint $table) {
            $table->index('reading_list_id');
        });
    }

    public function down(): void
    {
        Schema::table('item_reading_list', function (Blueprint $table) {
            $table->dropIndex(['reading_list_id']);
        });
    }
};
