<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The furniture in each brand's collection, its types, the pieces users
 * saved, and each piece's gallery. (The file keeps the name of its last
 * table: furniture is made here, after the questions its table shape and
 * base design point at.)
 */
return new class extends Migration
{
    public function up(): void
    {
        // The types a piece of furniture can be, which inquiries reference too, so
        // one type has one row and one name. FurnitureTypeSeeder fills it.
        Schema::create('furniture_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 100)->unique();
            $table->smallInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->softDeletesTz();

            $table->index(['is_active', 'sort_order']);
        });

        // A piece of furniture. A table's own shape and base design (set on the
        // Products page) are what its page's Inquire button picks for the client.
        Schema::create('furniture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('thumbnail_path', 255)->nullable();
            $table->foreignId('furniture_type_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->softDeletesTz();
            $table->foreignId('table_shape_option_id')->nullable()->constrained('detail_field_options')->nullOnDelete();
            $table->foreignId('table_base_design_option_id')->nullable()->constrained('detail_field_options')->nullOnDelete();

            $table->index('brand_id');
            $table->index('furniture_type_id');
            $table->index(['is_active', 'sort_order']);
        });

        // The furniture a user saved, like saved_stones.
        Schema::create('saved_furniture', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_id')->constrained('furniture')->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->primary(['user_id', 'furniture_id'], 'pk_saved_furniture');
            $table->index('furniture_id', 'idx_saved_furniture_furniture_id');
        });

        // Its gallery, as a stone has: its photos other than the thumbnail, in
        // their order, each with the caption its alt text reads.
        Schema::create('furniture_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('furniture_id')->constrained('furniture')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('alt_text', 255)->nullable();
            $table->smallInteger('sort_order');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['furniture_id', 'sort_order'], 'idx_furniture_images_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('furniture_images');
        Schema::dropIfExists('saved_furniture');
        Schema::dropIfExists('furniture');
        Schema::dropIfExists('furniture_types');
    }
};
