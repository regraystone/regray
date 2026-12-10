<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CORE+ Wellness Hub gets a second photo, from Sir Mark: its lounge, with the
 * Cipollino Ondulato reception counter behind it. It goes after the photos
 * the showcase has; the reception counter stays the cover. Only where the
 * showcase is there (archived included) and does not have it yet; a new
 * database gets it from ShowcaseSeeder (data/showcases.php). The photo has to
 * be in the public bucket (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const SLUG = 'core-wellness-hub';

    private const PHOTO = 'projects/611d1529446a27de9a375850ab44dbb4.jpg';

    public function up(): void
    {
        $showcaseId = DB::table('showcases')->where('slug', self::SLUG)->value('id');

        if ($showcaseId === null || DB::table('showcase_images')->where('showcase_id', $showcaseId)->where('path', self::PHOTO)->exists()) {
            return;
        }

        $now = now();

        DB::table('showcase_images')->insert([
            'showcase_id' => $showcaseId,
            'path' => self::PHOTO,
            'sort_order' => (int) DB::table('showcase_images')->where('showcase_id', $showcaseId)->max('sort_order') + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('showcase_images')
            ->whereIn('showcase_id', DB::table('showcases')->where('slug', self::SLUG)->select('id'))
            ->where('path', self::PHOTO)
            ->delete();
    }
};
