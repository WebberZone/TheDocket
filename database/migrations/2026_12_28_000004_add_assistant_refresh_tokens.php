<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('assistant_resource', 2048)->nullable();
            $table->timestamp('connection_expires_at')->nullable();
        });

        Schema::create('assistant_refresh_tokens', function (Blueprint $table) {
            $table->string('hash', 64)->primary();
            $table->foreignId('personal_access_token_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamp('used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_refresh_tokens');
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['assistant_resource', 'connection_expires_at']);
        });
    }
};
