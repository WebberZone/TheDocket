<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('feeds', function (Blueprint $table) {
            $table->id();
            $table->string('url', 2048)->unique();
            $table->string('title', 300)->nullable();
            $table->string('site_url', 2048)->nullable();
            $table->string('etag', 500)->nullable();
            $table->string('last_modified', 100)->nullable();
            // Hashes of entries already dealt with; null until the first check.
            $table->json('seen')->nullable();
            // How many entries the first check saves.
            $table->unsignedSmallInteger('backlog')->default(0);
            $table->unsignedSmallInteger('failures')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feeds');
    }
};
