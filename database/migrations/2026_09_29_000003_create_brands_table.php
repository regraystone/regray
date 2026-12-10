<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * The brands every product belongs to, before stones and furniture so
         * both can reference them. logo_path and thumbnail_path are paths on
         * the public disk (config('filesystems.public_disk')), which
         * BrandSeeder writes the logos to.
         */
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->string('logo_path', 255);
            $table->string('thumbnail_path', 255)->nullable();
            $table->string('tagline', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('website_url', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            // Archived on the Brands page: it drops out everywhere a brand is read, its
            // stones and furniture with it. Its row, files and slug stay.
            $table->timestampTz('archived_at')->nullable();
            // The logo's and thumbnail's original name, type and size, to show to people:
            // the stored file is named by a UUID. Null for the seeded brands.
            $table->string('logo_original_name', 255)->nullable();
            $table->string('logo_mime_type', 100)->nullable();
            $table->unsignedBigInteger('logo_size_bytes')->nullable();
            $table->string('thumbnail_original_name', 255)->nullable();
            $table->string('thumbnail_mime_type', 100)->nullable();
            $table->unsignedBigInteger('thumbnail_size_bytes')->nullable();

            $table->index(['is_active', 'sort_order']);
            // The Brands page lists the brands still on it, by display order and name.
            $table->index(['archived_at', 'sort_order', 'name'], 'brands_admin_list_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
