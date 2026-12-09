<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('reading_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('item_reading_list', function (Blueprint $table) {
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reading_list_id')->constrained()->cascadeOnDelete();
            $table->primary(['item_id', 'reading_list_id']);
            $table->index('reading_list_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_reading_list');
        Schema::dropIfExists('reading_lists');
    }
};
