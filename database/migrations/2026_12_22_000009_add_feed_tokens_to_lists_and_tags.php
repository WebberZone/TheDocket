<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        foreach (['reading_lists', 'tags'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Null means there is no feed.
                $table->string('feed_token', 40)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['reading_lists', 'tags'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['feed_token']);
                $table->dropColumn('feed_token');
            });
        }
    }
};
