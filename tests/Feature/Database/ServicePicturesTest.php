<?php

use App\Enums\PropertyType;
use App\Models\Service;
use App\Models\ServiceType;
use Database\Seeders\ServiceSeeder;

/** @return array{0: array<string, string|null>, 1: array<string, string|null>} Each type's and service's picture by slug. */
function servicePictures(): array
{
    return [
        ServiceType::query()->orderBy('slug')->pluck('thumbnail_path', 'slug')->all(),
        Service::query()->orderBy('slug')->pluck('thumbnail_path', 'slug')->all(),
    ];
}

it('gives every service type and service its own committed picture', function (): void {
    $this->seed(ServiceSeeder::class);
    [$types, $services] = servicePictures();

    expect(array_filter($types, fn (?string $path): bool => ! str_starts_with((string) $path, 'service-types/')))->toBe([])
        ->and(array_filter($services, fn (?string $path): bool => ! str_starts_with((string) $path, 'services/')))->toBe([]);

    $paths = [...array_values($types), ...array_values($services)];

    expect(array_unique($paths))->toHaveCount(count($paths))
        ->and(array_values(array_filter($paths, fn (string $path): bool => ! is_file(storage_path("app/public/{$path}")))))->toBe([]);
});

it('keeps a picture an admin uploaded when the seeder runs again', function (): void {
    $this->seed(ServiceSeeder::class);
    Service::query()->where('slug', 'flooring')->update(['thumbnail_path' => 'services/mine.jpg']);

    $this->seed(ServiceSeeder::class);

    expect(Service::query()->where('slug', 'flooring')->value('thumbnail_path'))->toBe('services/mine.jpg');
});

it('gives residential and commercial their own committed pictures, uploaded with the catalogue', function (): void {
    $paths = array_map(fn (PropertyType $type): string => $type->thumbnailPath(), PropertyType::cases());

    expect(array_unique($paths))->toHaveCount(count(PropertyType::cases()));

    foreach ($paths as $path) {
        expect($path)->toStartWith('property-types/')
            ->and(storage_path("app/public/{$path}"))->toBeFile();
    }

    // scripts/upload-catalog-images.sh uploads the folders this file commits.
    expect(file_get_contents(storage_path('app/public/.gitignore')))->toContain('!property-types/');
});

/** The migration that gives the seven applications Regray's own photos. */
function realApplicationPicturesMigration(): object
{
    return require database_path('migrations/2026_12_11_103440_use_real_application_pictures.php');
}

/** @return array<string, string|null> The seven applications' pictures by slug. */
function applicationPictures(): array
{
    return Service::query()
        ->whereIn('slug', ['countertop-backsplash', 'flooring', 'staircase', 'kitchen-islands', 'lavatories', 'reception-area', 'wall-cladding'])
        ->orderBy('slug')
        ->pluck('thumbnail_path', 'slug')
        ->all();
}

it('moves the seven applications from their old pictures to the real photos, and back', function (): void {
    $this->seed(ServiceSeeder::class);
    $seeded = applicationPictures();

    realApplicationPicturesMigration()->down();
    $before = applicationPictures();

    expect($before)->not->toBe($seeded)
        ->and(array_intersect($before, $seeded))->toBe([]);

    realApplicationPicturesMigration()->up();

    expect(applicationPictures())->toBe($seeded)
        ->and(Service::query()->where('slug', 'wall-cladding')->value('thumbnail_path'))->toBe('services/aaf31cf58b31da89ffefd40b437b40bb.jpg');
});

it('leaves an application picture an admin uploaded', function (): void {
    $this->seed(ServiceSeeder::class);
    realApplicationPicturesMigration()->down();
    Service::query()->where('slug', 'flooring')->update(['thumbnail_path' => 'services/mine.jpg']);

    realApplicationPicturesMigration()->up();

    expect(Service::query()->where('slug', 'flooring')->value('thumbnail_path'))->toBe('services/mine.jpg')
        ->and(Service::query()->where('slug', 'staircase')->value('thumbnail_path'))->toBe('services/d81a5eff6ba245d47602555429958d2e.jpg');
});

/** The migration that puts Wall Cladding first among the applications. */
function wallCladdingFirstMigration(): object
{
    return require database_path('migrations/2026_12_11_110103_put_wall_cladding_first.php');
}

/** @return list<string> The applications' slugs in their order. */
function applicationOrder(): array
{
    return Service::query()->where('is_application', true)->orderBy('sort_order')->pluck('slug')->all();
}

it('puts Wall Cladding ahead of Countertop and Backsplash, and back', function (): void {
    $this->seed(ServiceSeeder::class);
    $seeded = applicationOrder();

    expect(array_slice($seeded, 0, 2))->toBe(['wall-cladding', 'countertop-backsplash']);

    wallCladdingFirstMigration()->down();

    expect(array_slice(applicationOrder(), 0, 2))->toBe(['countertop-backsplash', 'wall-cladding']);

    wallCladdingFirstMigration()->up();

    expect(applicationOrder())->toBe($seeded);
});

it('leaves the applications alone when Wall Cladding is already first', function (): void {
    $this->seed(ServiceSeeder::class);
    $seeded = applicationOrder();

    wallCladdingFirstMigration()->up();

    expect(applicationOrder())->toBe($seeded);
});
