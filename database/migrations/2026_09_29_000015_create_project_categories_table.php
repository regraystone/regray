<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The categories a showcase (one of Regray's finished projects) is filed
 * under on the landing page and the News page: Residential, Commercial
 * Spaces, Wall Accents and the like. (The file keeps its first name,
 * from when showcases were called projects.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcase_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 100);
            $table->string('image_path', 255);
            $table->boolean('is_active');
            $table->smallInteger('sort_order');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('is_active');
        });

        DB::statement('CREATE UNIQUE INDEX idx_showcase_categories_name_lower ON showcase_categories (lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('showcase_categories');
    }
};
