<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a stone can be backlit (lit from behind, so it glows), asked of
 * each stone on the Inquire page where both its type and the service allow
 * it.
 *
 * `stone_types.is_backlit`: the type's stones can be backlit (Onyx,
 * Patagonia Quartzite). `services.offers_backlit`: the service asks it of
 * those stones (every service but Installation Only, which has no stones).
 * Under an application both the service and the application have to allow
 * it. `inquiry_stones.is_backlit`: the client's answer, null where it was
 * not asked. The unique row tells two rows apart by it too, so one stone
 * backlit and not is two rows; rolled back, rows that differ only by it
 * have to be merged first or the old index is refused.
 *
 * A database already in use gets the seeded values here; a new one gets
 * them from StoneSeeder and ServiceSeeder (data/stones.php,
 * data/services.php). Both are the admin's to change afterwards.
 */
return new class extends Migration
{
    private const BACKLIT_TYPES = ['onyx', 'patagonia-quartzite'];

    private const NO_BACKLIT_SERVICES = ['installation-only'];

    private const UNIQUE_COLUMNS = 'inquiry_id, stone_id, edge_profile_id, finish_id, slab_width, slab_length, slab_unit, thickness, thickness_unit';

    public function up(): void
    {
        Schema::table('stone_types', function (Blueprint $table) {
            $table->boolean('is_backlit')->default(false);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->boolean('offers_backlit')->default(false);
        });

        Schema::table('inquiry_stones', function (Blueprint $table) {
            $table->boolean('is_backlit')->nullable();
        });

        DB::statement('DROP INDEX idx_inquiry_stones_unique');
        DB::statement('CREATE UNIQUE INDEX idx_inquiry_stones_unique ON inquiry_stones ('.self::UNIQUE_COLUMNS.', is_backlit) NULLS NOT DISTINCT');

        DB::table('stone_types')->whereIn('slug', self::BACKLIT_TYPES)->update(['is_backlit' => true]);
        DB::table('services')->whereNotIn('slug', self::NO_BACKLIT_SERVICES)->update(['offers_backlit' => true]);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX idx_inquiry_stones_unique');

        Schema::table('inquiry_stones', function (Blueprint $table) {
            $table->dropColumn('is_backlit');
        });

        DB::statement('CREATE UNIQUE INDEX idx_inquiry_stones_unique ON inquiry_stones ('.self::UNIQUE_COLUMNS.') NULLS NOT DISTINCT');

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('offers_backlit');
        });

        Schema::table('stone_types', function (Blueprint $table) {
            $table->dropColumn('is_backlit');
        });
    }
};
