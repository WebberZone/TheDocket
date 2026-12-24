<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * @since 0.23.0
     */
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->timestamp('reminder_emailed_at')->nullable();
        });
    }

    /**
     * @since 0.23.0
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn('reminder_emailed_at');
        });
    }
};
