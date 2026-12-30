<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('extension_codes', function (Blueprint $table): void {
            $table->boolean('assistant_write')->default(false);
            $table->unsignedSmallInteger('assistant_days')->default(0);
            $table->string('resource', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('extension_codes', function (Blueprint $table): void {
            $table->dropColumn(['assistant_write', 'assistant_days', 'resource']);
        });
    }
};
