<?php

use App\Models\Stone;
use App\Models\StoneType;
use Database\Seeders\BrandSeeder;
use Database\Seeders\BrazilStonesSeeder;
use Database\Seeders\StoneSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Regray Stone's stone photos, replaced by HD ones on 5 December: the seeders
 * name the HD files, and the migration moves a database in use onto them.
 */
beforeEach(function (): void {
    $this->seed([BrandSeeder::class, StoneSeeder::class, BrazilStonesSeeder::class]);
    $this->migration = require database_path('migrations/2026_12_05_153116_replace_stone_photos_with_hd_ones.php');
});

/** @return array<string, string|null> Every stone's and stone type's photo, keyed by kind and slug. */
function stonePhotos(): array
{
    return [
        ...Stone::query()->orderBy('slug')->pluck('thumbnail_path', 'slug')->mapWithKeys(fn (?string $path, string $slug): array => ["stone:{$slug}" => $path])->all(),
        ...StoneType::query()->orderBy('slug')->pluck('thumbnail_path', 'slug')->mapWithKeys(fn (?string $path, string $slug): array => ["type:{$slug}" => $path])->all(),
    ];
}

it('seeds every stone and type with a committed HD photo, but Golden Black Marquina', function (): void {
    $photos = stonePhotos();
    $small = [];

    foreach ($photos as $key => $path) {
        $file = storage_path("app/public/{$path}");
        expect(is_file($file))->toBeTrue("{$key}: {$path}");

        if (getimagesize($file)[0] < 1200) {
            $small[] = $key;
        }
    }

    expect($small)->toBe(['stone:golden-black-marquina']);
});

it('moves a database in use onto the HD photos, gallery photos too, and back', function (): void {
    $seeded = stonePhotos();
    $stone = Stone::query()->where('slug', 'avocado-green-iii')->firstOrFail();

    $this->migration->down();
    $old = $stone->fresh()->thumbnail_path;
    DB::table('stone_images')->insert(['stone_id' => $stone->id, 'path' => $old, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);

    expect($old)->toBe('stones/5b7cb3dae550009c37ad0cb518f4d09f.png');

    $this->migration->up();

    expect(stonePhotos())->toBe($seeded)
        ->and(DB::table('stone_images')->where('stone_id', $stone->id)->value('path'))->toBe($seeded['stone:avocado-green-iii']);
});

it('leaves a photo uploaded on the Products page alone', function (): void {
    $this->migration->down();
    Stone::query()->where('slug', 'beige')->update(['thumbnail_path' => 'stones/mine.jpg']);

    $this->migration->up();

    expect(Stone::query()->where('slug', 'beige')->value('thumbnail_path'))->toBe('stones/mine.jpg');
});
