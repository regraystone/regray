<?php

use App\Models\Brand;
use Database\Seeders\BrandSeeder;

/*
 * A brand's Overview is its facts alone (and the live catalogue count), so
 * the Category and "See it at" rows the page used to add are facts now, and
 * Regray Stone has no "Based in" or "Installed".
 */
beforeEach(function (): void {
    $this->seed(BrandSeeder::class);
});

/** @return list<array{label: string, value: string}> */
function overviewFacts(string $slug): array
{
    return Brand::query()->where('slug', $slug)->firstOrFail()->facts()->get(['label', 'value'])
        ->map(fn ($fact): array => ['label' => $fact->label, 'value' => $fact->value])
        ->all();
}

const SEE_IT_AT = ['label' => 'See it at', 'value' => 'Regray showroom, Makati City'];

test('a fresh seed gives every brand its Category and "See it at", and Regray Stone no "Based in" or "Installed"', function (): void {
    expect(overviewFacts('regray-stone'))->toBe([
        ['label' => 'Services', 'value' => 'Sourcing, fabrication and installation, nationwide'],
        ['label' => 'Category', 'value' => 'Stone & Surfaces, Furniture & Interiors'],
        SEE_IT_AT,
    ]);

    foreach (Brand::query()->pluck('slug') as $slug) {
        $labels = array_column(overviewFacts($slug), 'label');

        expect($labels)->toContain('Category', 'See it at')
            ->and(count($labels))->toBeLessThanOrEqual(config('brands.facts_max'));
    }
});
