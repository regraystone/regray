<?php

use App\Models\Stone;
use App\Models\StoneType;
use Database\Seeders\BrandSeeder;
use Database\Seeders\BrazilStonesSeeder;
use Database\Seeders\StoneSeeder;

/*
 * Regray Stone's stone photos are HD ones: the seeders name the HD files.
 */
beforeEach(function (): void {
    $this->seed([BrandSeeder::class, StoneSeeder::class, BrazilStonesSeeder::class]);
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
