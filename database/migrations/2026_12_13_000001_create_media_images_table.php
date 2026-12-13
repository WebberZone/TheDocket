<?php

use App\Services\MediaIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('media_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('filename', 80);
            $table->unsignedBigInteger('bytes');
            $table->unsignedBigInteger('thumbnail_bytes')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_inline')->default(false);
            $table->boolean('is_screenshot')->default(false);
            $table->unsignedInteger('saved_at');
            $table->timestamps();

            $table->unique(['item_id', 'filename']);
            $table->index(['saved_at', 'id']);
            $table->index(['bytes', 'id']);
            $table->index(['is_featured', 'saved_at', 'id']);
            $table->index(['is_inline', 'saved_at', 'id']);
            $table->index(['is_screenshot', 'saved_at', 'id']);
        });

        app(MediaIndex::class)->rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('media_images');
    }
};
