<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('email_captures', function (Blueprint $table) {
            $table->id();
            // Kept after approval or dismissal, so a replay is not captured again.
            $table->string('message_hash', 64)->unique();
            $table->string('status', 16)->default('pending')->index();
            $table->string('sender');
            $table->string('author')->nullable();
            $table->string('subject', 300)->default('');
            $table->text('links')->nullable();
            $table->longText('html')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_captures');
    }
};
