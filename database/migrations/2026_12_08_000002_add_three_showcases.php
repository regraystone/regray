<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three more finished projects for the gallery and the landing page's Our
 * projects, from Sir Mark: Perfect B (a restaurant in Diliman, Quezon City,
 * its backlit bar wall in Ocean Blue quartzite), Cedo Wellness (a recovery
 * studio in Salcedo Village, Makati, its backlit walls in Pardo Brown onyx)
 * and CORE+ Wellness Hub (Rockwell, Makati, its reception counter in
 * Cipollino Ondulato marble).
 *
 * A database already in use gets them here; a new one gets them from
 * ShowcaseSeeder (data/showcases.php), which this copies. Each is left alone
 * where a showcase with its slug is already there (archived included), or
 * where its categories or stones are missing (not seeded yet). Their photos
 * have to be in the public bucket (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var list<array{slug: string, name: string, location: string, overview: string, photos: list<string>, categories: list<string>, stones: list<string>}> The first photo is the cover. */
    private const SHOWCASES = [
        [
            'slug' => 'perfect-b',
            'name' => 'Perfect B',
            'location' => 'Diliman, Quezon City',
            'overview' => 'Perfect B Restaurant is a dining destination offering a delightful selection of Filipino and international cuisine in a welcoming and sophisticated atmosphere. Known for its flavorful dishes, quality ingredients, and inviting ambiance, it provides an ideal setting for family gatherings, intimate celebrations, and memorable dining experiences. Its sweeping, backlit bar wall is clad in Ocean Blue quartzite from Brazil.',
            'photos' => [
                'projects/afc2631678f327e9030e03cf62dcfa54.jpg',
                'projects/c60e5f46f19efc37a0be44f37781d7e6.jpg',
                'projects/db1c4ab4e0414806274212d640b20b59.jpg',
            ],
            'categories' => ['commercial-spaces', 'wall-accents'],
            'stones' => ['ocean-blue-leather'],
        ],
        [
            'slug' => 'cedo-wellness',
            'name' => 'Cedo Wellness',
            'location' => 'Salcedo Village, Makati City',
            'overview' => 'Cedo Wellness is a premium recovery and wellness studio in Makati, focused on helping people recover, recharge, and reconnect through science-backed wellness experiences. Their philosophy centers on movement, recovery, and community, making recovery an essential part of a healthy lifestyle rather than an afterthought. Its backlit feature walls are Pardo Brown onyx from Turkey.',
            'photos' => [
                'projects/f44a0e64399d67fb0ed78a20729782cc.jpg',
                'projects/1c237130150c22596c85b29e3a0bda98.jpg',
            ],
            'categories' => ['commercial-spaces', 'wall-accents'],
            'stones' => ['pardo-brown-i', 'pardo-brown-ii'],
        ],
        [
            'slug' => 'core-wellness-hub',
            'name' => 'CORE+ Wellness Hub',
            'location' => 'Rockwell, Makati City',
            'overview' => 'A thoughtfully designed destination dedicated to holistic health and well-being. Bringing together fitness, recovery, nutrition, mindfulness, and lifestyle services in one integrated space, it empowers individuals to achieve balance in mind, body, and spirit. With modern facilities, expert guidance, and a welcoming environment, CORE+ Wellness Hub inspires healthier habits, meaningful connections, and sustainable wellness for every stage of life. Its curved reception counter is Cipollino Ondulato marble from Brazil.',
            'photos' => [
                'projects/44ca5328dbe42d9302547abdecbdf7cc.jpg',
            ],
            'categories' => ['commercial-spaces', 'fixtures'],
            'stones' => ['cipollino-ondulato-ii'],
        ],
    ];

    private const COMPLETED_YEAR = 2026;

    public function up(): void
    {
        foreach (self::SHOWCASES as $showcase) {
            $categoryIds = DB::table('showcase_categories')->whereIn('slug', $showcase['categories'])->pluck('id');
            $stoneIds = DB::table('stones')->whereIn('slug', $showcase['stones'])->pluck('id');

            if (DB::table('showcases')->where('slug', $showcase['slug'])->exists()
                || $categoryIds->count() !== count($showcase['categories'])
                || $stoneIds->count() !== count($showcase['stones'])) {
                continue;
            }

            DB::transaction(function () use ($showcase, $categoryIds, $stoneIds): void {
                $now = now();

                $showcaseId = DB::table('showcases')->insertGetId([
                    'slug' => $showcase['slug'],
                    'name' => $showcase['name'],
                    'completed_year' => self::COMPLETED_YEAR,
                    'location' => $showcase['location'],
                    'overview' => $showcase['overview'],
                    'thumbnail_path' => $showcase['photos'][0],
                    'is_published' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($showcase['photos'] as $order => $path) {
                    DB::table('showcase_images')->insert(['showcase_id' => $showcaseId, 'path' => $path, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now]);
                }

                foreach ($categoryIds as $categoryId) {
                    DB::table('category_showcase')->insert(['showcase_id' => $showcaseId, 'showcase_category_id' => $categoryId]);
                }

                foreach ($stoneIds as $stoneId) {
                    DB::table('showcase_stone')->insert(['showcase_id' => $showcaseId, 'stone_id' => $stoneId]);
                }
            });
        }
    }

    public function down(): void
    {
        // Only those this added, while they keep their cover: one given a new cover since stays.
        foreach (self::SHOWCASES as $showcase) {
            DB::table('showcases')->where('slug', $showcase['slug'])->where('thumbnail_path', $showcase['photos'][0])->delete();
        }
    }
};
