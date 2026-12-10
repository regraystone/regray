<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The categories each showcase is filed under. (The file keeps its first
 * name, from when showcases were called projects.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_showcase', function (Blueprint $table) {
            $table->foreignId('showcase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('showcase_category_id')->constrained()->restrictOnDelete();

            $table->primary(['showcase_id', 'showcase_category_id']);
            $table->index('showcase_category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_showcase');
    }
};
