<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The actual slab photo, shown second on the product page, for the stones the
 * studio has one for. Each goes at the end of the stone's gallery, after any
 * photos an admin already added, and only if the gallery doesn't hold it yet.
 * A stone that is missing or archived is skipped. A new database gets them
 * from data/stones.php.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> The photos to add, by stone slug, in order. */
    private const PHOTOS = [
        'volere-ii' => ['stones/11b9e633680bacbbcc2d788daae488f5.jpg'],
        'arabescato-white' => ['stones/037bde7666d9c0052034405cb092db48.jpg'],
        'burberry-pink' => ['stones/8c079ee706e8c5dc03648f87757fad6d.jpg'],
        'calacatta-viola-i' => ['stones/636d83e847e26d8bcb2afe20152d0c30.jpg'],
        'cipollino-ondulato-ii' => ['stones/c4a037f1ecb834631962181c9fb312a8.jpg'],
        'crema-marfil' => ['stones/9a4523137c2892fefcbd982ec832543b.jpg'],
        'emperador' => ['stones/99ccdc843010b4cec786d53f2386206f.jpg'],
        'golden-black-marquina' => ['stones/0a30a6f888a71c7fa66b75c8448c497f.jpg'],
        'shangrila-pearl-white' => ['stones/0b59e2d3d23e25fcbd86b626b9cf53ff.jpg'],
        'star-white' => ['stones/f82d36fe7e1f6658b5f1ad4957fc837d.jpg'],
        'verdi-alpi' => ['stones/975f3090cc8b2c16dac332ba5a69ad3f.jpg'],
        'picasso' => ['stones/46226a217a7ed1f10f931a7a54e55494.jpg'],
        'taj-mahal-polished' => ['stones/c3b8479269a80e4d90bbf30e55b45069.jpg'],
        'prisma-ii' => ['stones/6add71966d15d64961383f76047a56f1.jpg'],
        'royal-white-iii' => ['stones/c25c529016963496db32c4651f70678b.jpg'],
        'beige' => ['stones/0ca790177fa913f21e77f397cdbe60cf.jpg'],
        'silver' => ['stones/ab69d365b028dc0f2acda3041a8445d9.jpg'],
        'bronze-sand-granite' => ['stones/78f2cc61b8f25e28fedb1ce911d6d03b.jpg'],
        'crystal-beige-marble' => ['stones/f8b525c48455c3da15d1496c1eada4d3.jpg', 'stones/4ae0c2d8b38794a0757c68903fcdc3a4.jpg'],
        'crystal-gray-marble' => ['stones/295b851988e49b491ea6da4d40e8ec7f.jpg'],
        'crystal-white-marble' => ['stones/7385eb065f9fa4f9eccbcd05c8b67f42.jpg'],
        'limestone-ii' => ['stones/9e8a8a8346bf12ef9ead12855e08b43a.jpg'],
    ];

    public function up(): void
    {
        $stones = DB::table('stones')->whereIn('slug', array_keys(self::PHOTOS))->whereNull('deleted_at')->get(['id', 'slug', 'name']);
        $now = Date::now();

        DB::transaction(function () use ($stones, $now): void {
            foreach ($stones as $stone) {
                foreach (self::PHOTOS[$stone->slug] as $path) {
                    $gallery = DB::table('stone_images')->where('stone_id', $stone->id);

                    if ((clone $gallery)->where('path', $path)->exists()) {
                        continue;
                    }

                    $last = (clone $gallery)->max('sort_order');

                    DB::table('stone_images')->insert([
                        'stone_id' => $stone->id,
                        'path' => $path,
                        'alt_text' => $stone->name,
                        'sort_order' => $last === null ? 0 : (int) $last + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        $stoneIds = DB::table('stones')->whereIn('slug', array_keys(self::PHOTOS))->pluck('id', 'slug');

        DB::transaction(function () use ($stoneIds): void {
            foreach ($stoneIds as $slug => $stoneId) {
                DB::table('stone_images')->where('stone_id', $stoneId)->whereIn('path', self::PHOTOS[$slug])->delete();
            }
        });
    }
};
