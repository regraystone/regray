<?php

use App\Enums\PropertyType;
use App\Models\Service;
use App\Models\ServiceType;
use Database\Seeders\ServiceSeeder;

/** The migration that gives service types and services their pictures. */
function servicePicturesMigration(): object
{
    return require database_path('migrations/2026_11_30_000005_add_pictures_to_service_types_and_services.php');
}

/** @return array{0: array<string, string|null>, 1: array<string, string|null>} Each type's and service's picture by slug. */
function servicePictures(): array
{
    return [
        ServiceType::query()->orderBy('slug')->pluck('thumbnail_path', 'slug')->all(),
        Service::query()->orderBy('slug')->pluck('thumbnail_path', 'slug')->all(),
    ];
}

it('gives every service type and service its own committed picture, but Other Customized Furniture', function (): void {
    $this->seed(ServiceSeeder::class);
    [$types, $services] = servicePictures();

    expect(array_filter($types, fn (?string $path): bool => ! str_starts_with((string) $path, 'service-types/')))->toBe([])
        ->and(array_keys(array_filter($services, fn (?string $path): bool => $path === null)))->toBe(['other-customized-furniture'])
        ->and(array_filter($services, fn (?string $path): bool => $path !== null && ! str_starts_with($path, 'services/')))->toBe([]);

    $paths = [...array_values($types), ...array_values(array_filter($services))];

    expect(array_unique($paths))->toHaveCount(count($paths))
        ->and(array_values(array_filter($paths, fn (string $path): bool => ! is_file(storage_path("app/public/{$path}")))))->toBe([]);
});

it('gives a database in use the same pictures as the seeders, by slug', function (): void {
    $this->seed(ServiceSeeder::class);
    $seeded = servicePictures();

    // As a database in use has them: no pictures yet.
    servicePicturesMigration()->down();
    servicePicturesMigration()->up();

    expect(servicePictures())->toBe($seeded);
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
