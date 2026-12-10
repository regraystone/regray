<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();
            $table->foreignId('stone_type_id')->constrained()->restrictOnDelete();
            $table->string('slug', 100);
            $table->string('name', 150);
            $table->string('thumbnail_path', 255);
            $table->string('origin', 255);
            $table->boolean('is_active');
            $table->smallInteger('sort_order');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->softDeletesTz();
            // How big the pieces run, for a stone sold without set sizes (Crazy Cut's
            // irregular pieces): "Diameter 15–40 cm". Its sizes and thicknesses are stone_variants.
            $table->string('size_note', 100)->nullable();

            $table->index(['is_active', 'sort_order']);
            $table->index('brand_id');
            $table->index('stone_type_id');
        });

        DB::statement('CREATE UNIQUE INDEX idx_stones_name_unique_not_deleted ON stones (lower(name)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX idx_stones_slug_not_deleted ON stones (lower(slug)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('stones');
    }
};
