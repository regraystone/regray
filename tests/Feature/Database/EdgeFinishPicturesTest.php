<?php

use App\Models\EdgeProfile;
use App\Models\Finish;
use Database\Seeders\EdgeProfileSeeder;
use Database\Seeders\StoneSeeder;

/** The migration that gives edge profiles and finishes their pictures. */
function edgeFinishPicturesMigration(): object
{
    return require database_path('migrations/2026_11_30_000004_add_pictures_to_edge_profiles_and_finishes.php');
}

/**
 * Each row's picture by name.
 *
 * @param  class-string<EdgeProfile|Finish>  $model
 * @return array<string, string|null>
 */
function picturesByName(string $model): array
{
    return $model::query()->orderBy('name')->pluck('thumbnail_path', 'name')->all();
}

it('gives every edge profile and finish its picture, and the "advise me" ones none', function (): void {
    $this->seed([EdgeProfileSeeder::class, StoneSeeder::class]);

    foreach ([EdgeProfile::class => 'edge-profiles/', Finish::class => 'finishes/'] as $model => $folder) {
        $pictures = picturesByName($model);
        $advisory = $model::query()->where('is_advisory', true)->pluck('name')->all();

        expect(array_filter($pictures, fn (?string $path, string $name): bool => in_array($name, $advisory, true) ? $path !== null : ! str_starts_with((string) $path, $folder), ARRAY_FILTER_USE_BOTH))->toBe([])
            // Each picture is its own.
            ->and(array_unique(array_filter($pictures)))->toHaveCount(count(array_filter($pictures)));
    }
});

it('names only pictures that are committed', function (): void {
    $this->seed([EdgeProfileSeeder::class, StoneSeeder::class]);

    $paths = [...array_filter(picturesByName(EdgeProfile::class)), ...array_filter(picturesByName(Finish::class))];

    expect($paths)->not->toBeEmpty()
        ->and(array_values(array_filter($paths, fn (string $path): bool => ! is_file(storage_path("app/public/{$path}")))))->toBe([]);
});

it('gives a database in use the same pictures as the seeders, by name', function (): void {
    $this->seed([EdgeProfileSeeder::class, StoneSeeder::class]);
    $seeded = [picturesByName(EdgeProfile::class), picturesByName(Finish::class)];

    // As a database in use has them: no pictures yet.
    edgeFinishPicturesMigration()->down();
    edgeFinishPicturesMigration()->up();

    expect([picturesByName(EdgeProfile::class), picturesByName(Finish::class)])->toBe($seeded);
});
