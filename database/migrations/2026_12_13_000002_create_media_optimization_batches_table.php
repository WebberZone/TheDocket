<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('media_optimization_batches', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('run')->default(0);
            $table->boolean('running')->default(false);
            foreach (['total', 'converted', 'skipped', 'failed', 'saved'] as $counter) {
                $table->unsignedBigInteger($counter)->default(0);
            }
        });

        Schema::create('media_optimization_batch_items', function (Blueprint $table) {
            $table->unsignedBigInteger('media_image_id')->primary();
            $table->boolean('failed')->default(false);
            $table->index(['failed', 'media_image_id']);
        });

        DB::table('media_optimization_batches')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('media_optimization_batch_items');
        Schema::dropIfExists('media_optimization_batches');
    }
};
