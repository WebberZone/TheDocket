<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('screenshot_path')->nullable();
            $table->string('screenshot_status', 16)->nullable();
            $table->timestamp('screenshot_requested_at')->nullable();
            $table->timestamp('screenshot_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['screenshot_path', 'screenshot_status', 'screenshot_requested_at', 'screenshot_at']);
        });
    }
};
