<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        // Which extension a token belongs to; null for tokens made by hand.
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('client', 16)->nullable();
        });

        // Approvals waiting to be exchanged for a token; minutes-long and single-use.
        Schema::create('extension_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('challenge', 43);
            $table->string('redirect_uri', 2048);
            $table->string('client', 16);
            $table->string('name', 100);
            $table->timestamp('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extension_codes');
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn('client');
        });
    }
};
