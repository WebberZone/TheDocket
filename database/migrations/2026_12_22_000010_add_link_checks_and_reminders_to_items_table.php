<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            // Null means never checked.
            $table->timestamp('link_next_check_at')->nullable()->index();
            $table->timestamp('link_checked_at')->nullable();
            $table->unsignedSmallInteger('link_failures')->default(0);
            $table->timestamp('link_broken_at')->nullable()->index();
            $table->string('link_error', 500)->nullable();
            $table->date('remind_on')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex(['link_next_check_at']);
            $table->dropIndex(['link_broken_at']);
            $table->dropIndex(['remind_on']);
            $table->dropColumn(['link_next_check_at', 'link_checked_at', 'link_failures', 'link_broken_at', 'link_error', 'remind_on']);
        });
    }
};
