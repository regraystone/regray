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
