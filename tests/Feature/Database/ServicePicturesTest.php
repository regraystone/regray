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
