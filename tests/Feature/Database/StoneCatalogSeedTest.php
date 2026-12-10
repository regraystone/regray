<?php

use App\Models\Stone;
use App\Models\StoneType;
use Database\Seeders\StoneSeeder;

/*
 * The seeded stone catalogue: its seven types in their order, Granite with
 * its smooth stones only, and Monumental holding the rough-faced granite,
 * limestone, crazy-cut pieces and Warm Beige Granite. Crazy Cut and
 * Cobblestone are no types of their own.
 */

beforeEach(function (): void {
    $this->seed(StoneSeeder::class);
});

/** @return list<string> */
function seededStoneNames(string $typeSlug): array
{
    return Stone::query()
        ->whereHas('type', fn ($type) => $type->where('slug', $typeSlug))
        ->orderBy('sort_order')
        ->pluck('name')
        ->all();
}

it('seeds the seven stone types in their order', function (): void {
    expect(StoneType::query()->orderBy('sort_order')->pluck('name')->all())->toBe([
        'Patagonia Quartzite', 'Marble', 'Quartzite', 'Onyx', 'Travertine', 'Granite', 'Monumental',
    ]);
});

it('lists the stones type by type, in the types\' order', function (): void {
    $typeOrder = StoneType::query()->pluck('sort_order', 'id');
    $stones = Stone::query()->orderBy('sort_order')->get(['stone_type_id']);

    expect($stones->map(fn (Stone $stone): int => $typeOrder[$stone->stone_type_id])->all())
        ->toBe($stones->map(fn (Stone $stone): int => $typeOrder[$stone->stone_type_id])->sort()->values()->all());
});

it('keeps only the smooth stones in Granite', function (): void {
    expect(seededStoneNames('granite'))->toBe(['Cosmic Black', 'Golden Fusion']);
});

it('puts the crazy-cut, cobblestone, limestone and rough granite stones in Monumental', function (): void {
    expect(seededStoneNames('monumental'))->toBe([
        'Bronze Sand Granite',
        'Crystal Beige Marble',
        'Crystal Gray Marble',
        'Crystal White Marble',
        'Flamed + Brushed - Black',
        'Flamed - Gray',
        'Gold Vein Limetone',
        'Gray',
        'Ivory Limestone',
        'Limestone II',
        'Misty Beige',
        'Nimbus Granite',
        'Shutter Bronze Granite',
        'Shutter Grey Granite',
        'Warm Beige Granite',
    ]);
});

it('has no Crazy Cut or Cobblestone type, and no stone named after a type', function (): void {
    expect(StoneType::query()->whereIn('slug', ['crazy-cut', 'cobblestone'])->exists())->toBeFalse()
        // No duplicate name left for StoneSeeder to qualify with its type.
        ->and(Stone::query()->where('name', 'like', '% (Monumental)')->exists())->toBeFalse()
        ->and(Stone::query()->where('slug', 'like', '%-monumental')->exists())->toBeFalse()
        ->and(Stone::query()->count())->toBe(73);
});
