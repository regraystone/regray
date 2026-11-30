<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reception Area is a new application, offered under Slab Supply and
 * Installation and Installation Only like Wall Cladding. It asks each stone
 * its edge profile and finish (both required) and the project Bookmatch (not
 * required), and is offered for Wall Cladding's stone types. Every service
 * with stones offers backlit, so it does too.
 *
 * A database already in use gets it here; a new one gets it from
 * ServiceSeeder and StoneSeeder (data/services.php, data/stones.php). A
 * database that already has a Reception Area, by slug or by name, or has no
 * Natural Stone & Installation type, is left alone.
 */
return new class extends Migration
{
    private const SLUG = 'reception-area';

    private const NAME = 'Reception Area';

    private const TYPE = 'natural-stone-applications';

    /** The questions it asks, in order, each with whether it has to be answered. */
    private const FIELDS = ['edge_profile' => true, 'finish' => true, 'bookmatch' => false];

    private const FEATURES = ['Reception counters and desks', 'Feature walls behind the desk', 'Nationwide installation'];

    /** Wall Cladding's stone types, as seeded. */
    private const STONE_TYPES = ['crazy-cut', 'granite', 'marble', 'monumental', 'onyx', 'patagonia-quartzite', 'quartzite', 'travertine'];

    public function up(): void
    {
        $typeId = DB::table('service_types')->where('slug', self::TYPE)->value('id');
        $exists = DB::table('services')
            ->where('slug', self::SLUG)
            ->orWhereRaw('lower(name) = ?', [mb_strtolower(self::NAME)])
            ->exists();

        if ($typeId === null || $exists) {
            return;
        }

        DB::transaction(function () use ($typeId): void {
            $now = now();

            $serviceId = DB::table('services')->insertGetId([
                'service_type_id' => $typeId,
                'slug' => self::SLUG,
                'name' => self::NAME,
                'description' => 'Natural stone for reception counters, feature walls and lobby floors.',
                'requires_stones' => true,
                'fulfillment' => 'installed',
                'sort_order' => (int) DB::table('services')->where('service_type_id', $typeId)->max('sort_order') + 1,
                'has_applications' => false,
                'is_application' => true,
                'offers_backlit' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('service_features')->insert(array_map(
                fn (string $text, int $position): array => ['service_id' => $serviceId, 'sort_order' => $position, 'text' => $text],
                self::FEATURES,
                array_keys(self::FEATURES),
            ));

            // Only the questions this database has; one an admin deleted is not brought back.
            $fieldIds = DB::table('detail_fields')->whereIn('slug', array_keys(self::FIELDS))->pluck('id', 'slug');
            $position = 0;

            foreach (self::FIELDS as $slug => $required) {
                if (isset($fieldIds[$slug])) {
                    DB::table('service_detail_fields')->insert([
                        'service_id' => $serviceId,
                        'detail_field_id' => $fieldIds[$slug],
                        'sort_order' => $position++,
                        'is_required' => $required,
                    ]);
                }
            }

            DB::table('service_stone_type')->insert(DB::table('stone_types')
                ->whereIn('slug', self::STONE_TYPES)
                ->pluck('id')
                ->map(fn (int $typeId): array => ['service_id' => $serviceId, 'stone_type_id' => $typeId])
                ->all());
        });
    }

    /**
     * Reception Area is no longer offered. It is deleted only while no
     * inquiry names it; otherwise it is switched off, so those still read.
     */
    public function down(): void
    {
        $serviceId = DB::table('services')->where('slug', self::SLUG)->value('id');

        if ($serviceId === null) {
            return;
        }

        $used = DB::table('inquiries')->where('application_id', $serviceId)->orWhere('service_id', $serviceId)->exists();

        $used
            ? DB::table('services')->where('id', $serviceId)->update(['is_active' => false, 'updated_at' => now()])
            : DB::table('services')->where('id', $serviceId)->delete();
    }
};
