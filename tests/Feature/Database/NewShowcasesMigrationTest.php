<?php

use App\Models\Showcase;
use Database\Seeders\ShowcaseCategorySeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StoneSeeder;

const NEW_SHOWCASES = ['perfect-b', 'cedo-wellness', 'core-wellness-hub'];

/** The migration that adds Perfect B, Cedo Wellness and CORE+ Wellness Hub to a database already in use. */
function newShowcasesMigration(): object
{
    return require database_path('migrations/2026_12_08_000002_add_three_showcases.php');
}

/** The migration that gives CORE+ Wellness Hub its lounge photo, after the one above. */
function coreLoungePhotoMigration(): object
{
    return require database_path('migrations/2026_12_09_140929_add_core_wellness_hub_lounge_photo.php');
}

/** @return list<string> CORE+ Wellness Hub's photos, in order. */
function corePhotos(): array
{
    return Showcase::query()->withTrashed()->where('slug', 'core-wellness-hub')->sole()->images()->orderBy('sort_order')->pluck('path')->all();
}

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

it('adds the three to a database in use as the seeders write them, in order, and only once', function (): void {
    $seeded = newShowcases();

    // As a database in use has it: without them.
    Showcase::query()->whereIn('slug', NEW_SHOWCASES)->forceDelete();

    newShowcasesMigration()->up();
    newShowcasesMigration()->up();
    coreLoungePhotoMigration()->up();

    expect(Showcase::query()->withTrashed()->whereIn('slug', NEW_SHOWCASES)->count())->toBe(3)
        ->and(newShowcases())->toBe($seeded)
        ->and(array_keys($seeded))->toBe(NEW_SHOWCASES)
        ->and(array_map(fn (array $showcase): array => [$showcase['details']['location'], $showcase['details']['completed_year'], $showcase['stones'], $showcase['categories']], $seeded))->toBe([
            'perfect-b' => ['Diliman, Quezon City', 2026, ['ocean-blue-leather'], ['commercial-spaces', 'wall-accents']],
            'cedo-wellness' => ['Salcedo Village, Makati City', 2026, ['pardo-brown-i', 'pardo-brown-ii'], ['commercial-spaces', 'wall-accents']],
            'core-wellness-hub' => ['Rockwell, Makati City', 2026, ['cipollino-ondulato-ii'], ['commercial-spaces', 'fixtures']],
        ]);
});

it('ships their photos with the code, for the public bucket', function (): void {
    foreach (newShowcases() as $showcase) {
        foreach ($showcase['photos'] as $path) {
            expect(storage_path("app/public/{$path}"))->toBeFile();
        }
    }
});

it('adds only the ones missing, and leaves one already there alone, archived included', function (): void {
    Showcase::query()->where('slug', 'perfect-b')->sole()->delete();
    Showcase::query()->where('slug', 'cedo-wellness')->forceDelete();

    newShowcasesMigration()->up();

    expect(Showcase::query()->where('slug', 'perfect-b')->exists())->toBeFalse()
        ->and(Showcase::query()->withTrashed()->where('slug', 'perfect-b')->count())->toBe(1)
        ->and(Showcase::query()->where('slug', 'cedo-wellness')->count())->toBe(1);
});

it('takes them away when rolled back, but keeps one given a new cover', function (): void {
    Showcase::query()->where('slug', 'core-wellness-hub')->update(['thumbnail_path' => 'projects/new-cover.jpg']);

    newShowcasesMigration()->down();

    expect(Showcase::query()->withTrashed()->whereIn('slug', NEW_SHOWCASES)->pluck('slug')->all())->toBe(['core-wellness-hub']);
});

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
