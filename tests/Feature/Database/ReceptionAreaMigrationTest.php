<?php

use App\Models\Service;
use Database\Seeders\ServiceSeeder;
use Database\Seeders\ServiceStoneTypeSeeder;
use Database\Seeders\StoneSeeder;

/** The migration that adds Reception Area to a database already in use. */
function receptionAreaMigration(): object
{
    return require database_path('migrations/2026_11_30_000002_add_reception_area.php');
}

/** Reception Area as Inquire offers it: its questions, stone types, features and flags. */
function receptionArea(): array
{
    $service = Service::query()->with(['detailFields', 'stoneTypes', 'features'])->where('slug', 'reception-area')->sole();

    return [
        'questions' => $service->detailFields->sortBy('pivot.sort_order')->map(fn ($field): string => $field->slug.($field->pivot->is_required ? '' : ' (optional)'))->values()->all(),
        'stoneTypes' => $service->stoneTypes->pluck('slug')->sort()->values()->all(),
        'features' => $service->features->sortBy('sort_order')->pluck('text')->all(),
        'flags' => $service->only(['is_application', 'requires_stones', 'offers_backlit', 'is_active']),
    ];
}

it('adds Reception Area to a database in use as the seeders write it, and only once', function (): void {
    $this->seed([ServiceSeeder::class, StoneSeeder::class, ServiceStoneTypeSeeder::class]);
    $seeded = receptionArea();

    // As a database in use has it: without Reception Area.
    Service::query()->where('slug', 'reception-area')->sole()->delete();

    receptionAreaMigration()->up();
    receptionAreaMigration()->up();

    expect(Service::query()->where('slug', 'reception-area')->count())->toBe(1)
        ->and(receptionArea())->toBe($seeded)
        ->and($seeded['questions'])->toBe(['edge_profile', 'finish', 'bookmatch (optional)'])
        ->and($seeded['flags'])->toBe(['is_application' => true, 'requires_stones' => true, 'offers_backlit' => true, 'is_active' => true]);
});

it('leaves alone a Reception Area an admin already made', function (): void {
    $this->seed([ServiceSeeder::class, StoneSeeder::class, ServiceStoneTypeSeeder::class]);
    Service::query()->where('slug', 'reception-area')->sole()->update(['slug' => 'lobby-counter', 'name' => 'reception area']);

    receptionAreaMigration()->up();

    expect(Service::query()->where('slug', 'reception-area')->exists())->toBeFalse();
});

it('is deleted when rolled back while no inquiry names it', function (): void {
    $this->seed([ServiceSeeder::class, StoneSeeder::class, ServiceStoneTypeSeeder::class]);

    receptionAreaMigration()->down();

    expect(Service::query()->where('slug', 'reception-area')->exists())->toBeFalse();
});
