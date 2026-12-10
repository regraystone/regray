<?php

use App\Models\Stone;
use App\Models\StoneType;
use Database\Seeders\StoneSeeder;
use Illuminate\Support\Facades\DB;

/** The migration that puts Marble before Quartzite. */
function marbleBeforeQuartziteMigration(): object
{
    return require database_path('migrations/2026_12_10_101443_put_marble_before_quartzite.php');
}

/** @return list<string> The stone types' slugs, in their order. */
function stoneTypeOrder(): array
{
    return StoneType::query()->orderBy('sort_order')->pluck('slug')->all();
}

/** @return list<string> Each stone's type, the stones in their order. */
function stoneTypeOfEachStone(): array
{
    return Stone::query()->with('type:id,slug')->orderBy('sort_order')->get()->map(fn (Stone $stone): string => $stone->type->slug)->unique()->values()->all();
}

beforeEach(function (): void {
    $this->seed(StoneSeeder::class);
});

it('moves Marble and its stones ahead of Quartzite on a database seeded the old way, and back', function (): void {
    marbleBeforeQuartziteMigration()->down();
    expect(array_slice(stoneTypeOrder(), 0, 3))->toBe(['patagonia-quartzite', 'quartzite', 'marble'])
        ->and(array_slice(stoneTypeOfEachStone(), 0, 3))->toBe(['patagonia-quartzite', 'quartzite', 'marble']);

    marbleBeforeQuartziteMigration()->up();
    expect(stoneTypeOrder())->toBe(['patagonia-quartzite', 'marble', 'quartzite', 'onyx', 'travertine', 'granite', 'monumental'])
        ->and(stoneTypeOfEachStone())->toBe(stoneTypeOrder());
});

it('leaves an order where Marble is already ahead of Quartzite', function (): void {
    $before = DB::table('stones')->orderBy('id')->pluck('sort_order', 'id')->all();

    marbleBeforeQuartziteMigration()->up();

    expect(array_slice(stoneTypeOrder(), 0, 3))->toBe(['patagonia-quartzite', 'marble', 'quartzite'])
        ->and(DB::table('stones')->orderBy('id')->pluck('sort_order', 'id')->all())->toBe($before);
});
