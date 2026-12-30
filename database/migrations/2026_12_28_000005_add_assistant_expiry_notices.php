<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('extension_codes', function (Blueprint $table) {
            $table->boolean('assistant_expiry_notice')->default(false);
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->boolean('assistant_expiry_notice')->default(false);
            $table->timestamp('assistant_expiry_noticed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('extension_codes', function (Blueprint $table) {
            $table->dropColumn('assistant_expiry_notice');
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn(['assistant_expiry_notice', 'assistant_expiry_noticed_at']);
        });
    }
};
