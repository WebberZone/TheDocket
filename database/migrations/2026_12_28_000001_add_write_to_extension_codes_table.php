<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        // Whether the owner also let an assistant save and organize.
        Schema::table('extension_codes', function (Blueprint $table) {
            $table->boolean('write')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('extension_codes', function (Blueprint $table) {
            $table->dropColumn('write');
        });
    }
};
