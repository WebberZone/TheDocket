<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            // The quote and a little text either side anchor it to the article.
            $table->text('quote');
            $table->string('prefix', 100)->default('');
            $table->string('suffix', 100)->default('');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('highlights');
    }
};
