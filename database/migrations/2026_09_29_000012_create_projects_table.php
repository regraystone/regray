<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A showcase: one of Regray's finished projects, shown on the landing page
 * and the News page and managed on the admin's Showcase page. (The file
 * keeps its first name, from when showcases were called projects.)
 *
 * The thumbnail's original name, type and size are kept to show to people:
 * the stored file is named by a UUID (StoredFileName). Null for the seeded
 * showcases, whose images were committed. The slug is unique among every
 * showcase, archived (soft-deleted) ones included, so an archived one's link
 * is never given to another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcases', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100);
            $table->string('name', 150);
            $table->smallInteger('completed_year');
            $table->string('location', 255);
            $table->text('overview');
            $table->string('thumbnail_path', 255);
            $table->boolean('is_published');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->softDeletesTz();
            $table->string('thumbnail_original_name', 255)->nullable();
            $table->string('thumbnail_mime_type', 100)->nullable();
            $table->unsignedBigInteger('thumbnail_size_bytes')->nullable();

            $table->index(['is_published', 'completed_year']);
        });

        DB::statement('CREATE UNIQUE INDEX idx_showcases_slug ON showcases (slug)');
        DB::statement('ALTER TABLE showcases ADD CONSTRAINT chk_showcases_completed_year CHECK (completed_year BETWEEN 1900 AND 2100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('showcases');
    }
};
