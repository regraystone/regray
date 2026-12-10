<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A showcase's gallery, in order. A photo's alt text is its file's own name
 * (ShowcaseImage::label()); its original name, type and size are kept to
 * show to people, null for the seeded photos. (The file keeps its first
 * name, from when showcases were called projects.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcase_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('showcase_id')->constrained()->cascadeOnDelete();
            $table->string('path', 255);
            $table->smallInteger('sort_order');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();

            $table->unique(['showcase_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showcase_images');
    }
};
