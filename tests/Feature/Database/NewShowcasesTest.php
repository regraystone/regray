<?php

use App\Models\Showcase;
use Database\Seeders\ShowcaseCategorySeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StoneSeeder;

const NEW_SHOWCASES = ['perfect-b', 'cedo-wellness', 'core-wellness-hub'];

/**
 * Each as the gallery shows it: its details, photos, categories and stones.
 *
 * @return array<string, array<string, mixed>>
 */
function newShowcases(): array
{
    return Showcase::query()->with(['images', 'categories', 'stones'])->whereIn('slug', NEW_SHOWCASES)->orderBy('id')->get()
        ->mapWithKeys(fn (Showcase $showcase): array => [$showcase->slug => [
            'details' => $showcase->only(['name', 'completed_year', 'location', 'overview', 'thumbnail_path', 'is_published']),
            'photos' => $showcase->images->sortBy('sort_order')->pluck('path')->values()->all(),
            'categories' => $showcase->categories->pluck('slug')->sort()->values()->all(),
            'stones' => $showcase->stones->pluck('slug')->sort()->values()->all(),
        ]])
        ->all();
}

beforeEach(function (): void {
    $this->seed([StoneSeeder::class, ShowcaseCategorySeeder::class, ShowcaseSeeder::class]);
});

it('ships their photos with the code, for the public bucket', function (): void {
    foreach (newShowcases() as $showcase) {
        foreach ($showcase['photos'] as $path) {
            expect(storage_path("app/public/{$path}"))->toBeFile();
        }
    }
});

/** The migration that gives CORE+ Wellness Hub its lounge photo. */
function coreLoungePhotoMigration(): object
{
    return require database_path('migrations/2026_12_09_140929_add_core_wellness_hub_lounge_photo.php');
}

/** @return list<string> CORE+ Wellness Hub's photos, in order. */
function corePhotos(): array
{
    return Showcase::query()->withTrashed()->where('slug', 'core-wellness-hub')->sole()->images()->orderBy('sort_order')->pluck('path')->all();
}

it('adds the lounge photo of CORE+ Wellness Hub after its cover, once, and takes it back', function (): void {
    coreLoungePhotoMigration()->down();

    expect(corePhotos())->toBe(['projects/44ca5328dbe42d9302547abdecbdf7cc.jpg']);

    coreLoungePhotoMigration()->up();
    coreLoungePhotoMigration()->up();

    expect(corePhotos())->toBe(['projects/44ca5328dbe42d9302547abdecbdf7cc.jpg', 'projects/611d1529446a27de9a375850ab44dbb4.jpg'])
        ->and(Showcase::query()->where('slug', 'core-wellness-hub')->value('thumbnail_path'))->toBe('projects/44ca5328dbe42d9302547abdecbdf7cc.jpg');
});

it('gives no photo where CORE+ Wellness Hub is not there', function (): void {
    Showcase::query()->where('slug', 'core-wellness-hub')->forceDelete();

    coreLoungePhotoMigration()->up();

    expect(Showcase::query()->withTrashed()->where('slug', 'core-wellness-hub')->exists())->toBeFalse();
});
