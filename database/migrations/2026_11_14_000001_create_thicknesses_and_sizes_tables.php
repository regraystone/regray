<?php

use App\Enums\SizeUnit;
use App\Enums\ThicknessUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A stone is offered in several thicknesses and sizes, and most of them are
 * shared: 20 mm or 160 x 320 cm is one row however many stones come in it.
 * So both are lists of their own, which a stone's variants (`stone_variants`,
 * a size and a thickness it comes in together) point at.
 *
 * Each carries its unit, since a slab may be listed in millimetres, metres or
 * inches; the same number in two units is two rows. The numbers are decimals
 * so 0.75 in or 1.6 x 3.2 m can be listed as they are quoted. `sort_order`
 * places an option before the numbers do, for one a supplier wants first.
 *
 * Archived on the Products pages (`deleted_at`, the soft delete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('thicknesses', function (Blueprint $table): void {
            $table->id();
            $table->decimal('value', 6, 2);
            $table->string('unit', 5);
            $table->smallInteger('sort_order');
            $table->softDeletesTz();

            $table->unique(['value', 'unit']);
        });

        Schema::create('sizes', function (Blueprint $table): void {
            $table->id();
            $table->decimal('width', 8, 2);
            $table->decimal('length', 8, 2);
            $table->string('unit', 5);
            $table->smallInteger('sort_order');
            $table->softDeletesTz();

            $table->unique(['width', 'length', 'unit']);
        });

        DB::statement('ALTER TABLE thicknesses ADD CONSTRAINT chk_thicknesses_value_positive CHECK (value > 0)');
        DB::statement('ALTER TABLE thicknesses ADD CONSTRAINT chk_thicknesses_unit CHECK (unit IN ('.self::quoted(ThicknessUnit::values()).'))');
        DB::statement('ALTER TABLE sizes ADD CONSTRAINT chk_sizes_width_positive CHECK (width > 0)');
        DB::statement('ALTER TABLE sizes ADD CONSTRAINT chk_sizes_length_positive CHECK (length > 0)');
        DB::statement('ALTER TABLE sizes ADD CONSTRAINT chk_sizes_unit CHECK (unit IN ('.self::quoted(SizeUnit::values()).'))');
    }

    public function down(): void
    {
        Schema::dropIfExists('sizes');
        Schema::dropIfExists('thicknesses');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(fn (string $value): string => "'{$value}'", $values));
    }
};
