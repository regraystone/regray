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

it('gives every service type and service its own committed picture', function (): void {
    $this->seed(ServiceSeeder::class);
    [$types, $services] = servicePictures();

    expect(array_filter($types, fn (?string $path): bool => ! str_starts_with((string) $path, 'service-types/')))->toBe([])
        ->and(array_filter($services, fn (?string $path): bool => ! str_starts_with((string) $path, 'services/')))->toBe([]);

    $paths = [...array_values($types), ...array_values($services)];

    expect(array_unique($paths))->toHaveCount(count($paths))
        ->and(array_values(array_filter($paths, fn (string $path): bool => ! is_file(storage_path("app/public/{$path}")))))->toBe([]);
});

it('gives a database in use the same pictures as the seeders, by slug', function (): void {
    $this->seed(ServiceSeeder::class);
    $seeded = servicePictures();

    // As a database in use has them: no pictures yet, then the first pictures, then the four replaced on 1 December, then Other Customized Furniture's.
    servicePicturesMigration()->down();
    servicePicturesMigration()->up();
    (require database_path('migrations/2026_12_01_000004_replace_four_service_pictures.php'))->up();
    (require database_path('migrations/2026_12_06_000001_add_other_customized_furniture_picture.php'))->up();

    expect(servicePictures())->toBe($seeded);
});

it('gives Other Customized Furniture its picture only where it has none, and takes back only that one', function (): void {
    $this->seed(ServiceSeeder::class);
    $migration = require database_path('migrations/2026_12_06_000001_add_other_customized_furniture_picture.php');
    $picture = fn (): ?string => Service::query()->where('slug', 'other-customized-furniture')->value('thumbnail_path');

    $migration->down();
    expect($picture())->toBeNull();

    $migration->up();
    expect($picture())->toBe('services/0f23a091173762b006969e62417f6ca9.jpg');

    // One uploaded on the Services page stays, both ways.
    Service::query()->where('slug', 'other-customized-furniture')->update(['thumbnail_path' => 'services/mine.jpg']);
    $migration->up();
    $migration->down();

    expect($picture())->toBe('services/mine.jpg');
});

it('moves the four replaced pictures only where still seeded, and back', function (): void {
    $this->seed(ServiceSeeder::class);
    $seeded = servicePictures();
    $replacement = require database_path('migrations/2026_12_01_000004_replace_four_service_pictures.php');
    Service::query()->where('slug', 'installation-only')->update(['thumbnail_path' => 'services/mine.jpg']);

    $replacement->down();

    expect(ServiceType::query()->where('slug', 'natural-stone-applications')->value('thumbnail_path'))->toBe('service-types/87cbeb66a2e523c304b9b3a9853f00f1.jpg')
        ->and(Service::query()->where('slug', 'wall-cladding')->value('thumbnail_path'))->toBe('services/05f49bf7506ed6e0c2e98c915c369e48.jpg');

    $replacement->up();

    expect(servicePictures()[0])->toBe($seeded[0])
        ->and(Service::query()->where('slug', 'wall-cladding')->value('thumbnail_path'))->toBe($seeded[1]['wall-cladding'])
        // An admin's own upload is left alone.
        ->and(Service::query()->where('slug', 'installation-only')->value('thumbnail_path'))->toBe('services/mine.jpg');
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
