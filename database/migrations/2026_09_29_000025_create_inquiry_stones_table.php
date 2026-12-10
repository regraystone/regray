<?php

use App\Enums\SizeUnit;
use App\Enums\ThicknessUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The stones of an inquiry, one row per stone and the stone-scope answers its
 * service asks (`service_detail_fields`): `quantity`, the slab size, the
 * thickness, `edge_profile_id`, `finish_id` and `is_backlit` hold only those,
 * and stay NULL for a question the service does not ask (only the slab
 * services ask how many pieces, the slab size and the thickness).
 *
 * The slab size and the thickness are numbers and a unit rather than free
 * text, so "160 x 320 cm" asked on one inquiry is the same size as on the
 * next and can be matched against what a stone is offered in. Each is all
 * set or all null. `is_backlit` is the client's answer to whether the stone
 * is lit from behind, null where it was not asked.
 *
 * The unique index treats NULLs as equal, so the same stone with the same
 * answers is one row; one stone backlit and not is two.
 */
return new class extends Migration
{
    private const UNIQUE_COLUMNS = 'inquiry_id, stone_id, edge_profile_id, finish_id, slab_width, slab_length, slab_unit, thickness, thickness_unit, is_backlit';

    public function up(): void
    {
        Schema::create('inquiry_stones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stone_id')->constrained()->restrictOnDelete();
            $table->foreignId('edge_profile_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('finish_id')->nullable()->constrained()->restrictOnDelete();
            $table->smallInteger('quantity')->nullable();
            $table->smallInteger('sort_order');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->decimal('slab_width', 8, 2)->nullable();
            $table->decimal('slab_length', 8, 2)->nullable();
            $table->string('slab_unit', 5)->nullable();
            $table->decimal('thickness', 6, 2)->nullable();
            $table->string('thickness_unit', 5)->nullable();
            $table->boolean('is_backlit')->nullable();

            $table->index('stone_id');
        });

        DB::statement('CREATE UNIQUE INDEX idx_inquiry_stones_unique ON inquiry_stones ('.self::UNIQUE_COLUMNS.') NULLS NOT DISTINCT');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_quantity CHECK (quantity BETWEEN 1 AND 9999)');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_slab_size_complete CHECK ((slab_width IS NULL AND slab_length IS NULL AND slab_unit IS NULL) OR (slab_width IS NOT NULL AND slab_length IS NOT NULL AND slab_unit IS NOT NULL))');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_thickness_complete CHECK ((thickness IS NULL AND thickness_unit IS NULL) OR (thickness IS NOT NULL AND thickness_unit IS NOT NULL))');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_slab_positive CHECK (slab_width > 0 AND slab_length > 0)');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_thickness_positive CHECK (thickness > 0)');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_slab_unit CHECK (slab_unit IN ('.self::quoted(SizeUnit::values()).'))');
        DB::statement('ALTER TABLE inquiry_stones ADD CONSTRAINT chk_inquiry_stones_thickness_unit CHECK (thickness_unit IN ('.self::quoted(ThicknessUnit::values()).'))');
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_stones');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(fn (string $value): string => "'{$value}'", $values));
    }
};
