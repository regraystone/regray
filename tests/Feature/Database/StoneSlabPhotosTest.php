<?php

use App\Models\Stone;
use Database\Seeders\BrandSeeder;
use Database\Seeders\StoneSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The actual slab photo, second on a stone's product page, for the stones the
 * studio has one for.
 */
beforeEach(function (): void {
    $this->seed([BrandSeeder::class, StoneSeeder::class]);
});

function slabPhotosMigration(): object
{
    return require database_path('migrations/2026_12_12_115501_add_actual_slab_photos_to_stone_galleries.php');
}

/** @return list<string> The stone's gallery paths, in order. */
function slabGalleryOf(string $slug): array
{
    return Stone::query()->where('slug', $slug)->sole()->images()->orderBy('sort_order')->pluck('path')->all();
}

it('seeds the slab photos as committed files, second on the product page', function (): void {
    $stones = Stone::query()->whereHas('images')->with('images')->orderBy('slug')->get();

    expect($stones)->toHaveCount(22)
        ->and(slabGalleryOf('crystal-beige-marble'))->toBe(['stones/f8b525c48455c3da15d1496c1eada4d3.jpg', 'stones/4ae0c2d8b38794a0757c68903fcdc3a4.jpg']);

    foreach ($stones->flatMap->images as $image) {
        expect(is_file(storage_path("app/public/{$image->path}")))->toBeTrue($image->path);
    }

    $this->get(route('brands.stones.show', ['brand' => 'regray-stone', 'stone' => 'arabescato-white']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('stone.data.gallery.0.src', '/storage/stones/037bde7666d9c0052034405cb092db48.jpg'));
});

it('leaves a gallery an admin arranged when it seeds again', function (): void {
    $stone = Stone::query()->where('slug', 'arabescato-white')->sole();
    $stone->images()->delete();
    $stone->images()->create(['path' => 'stones/admin-upload.jpg', 'sort_order' => 0]);

    $this->seed(StoneSeeder::class);

    expect(slabGalleryOf('arabescato-white'))->toBe(['stones/admin-upload.jpg']);
});

it('adds the slab photos after any an admin added, once, and takes only them off again', function (): void {
    Stone::query()->where('slug', 'arabescato-white')->sole()->images()->delete();
    Stone::query()->where('slug', 'emperador')->sole()->images()->delete();
    $admin = Stone::query()->where('slug', 'emperador')->sole()->images()->create(['path' => 'stones/admin-upload.jpg', 'sort_order' => 0]);

    slabPhotosMigration()->up();
    slabPhotosMigration()->up();

    expect(slabGalleryOf('arabescato-white'))->toBe(['stones/037bde7666d9c0052034405cb092db48.jpg'])
        ->and(slabGalleryOf('emperador'))->toBe(['stones/admin-upload.jpg', 'stones/99ccdc843010b4cec786d53f2386206f.jpg'])
        ->and(slabGalleryOf('crystal-beige-marble'))->toHaveCount(2);

    slabPhotosMigration()->down();

    expect(slabGalleryOf('arabescato-white'))->toBe([])
        ->and(slabGalleryOf('emperador'))->toBe([$admin->path])
        ->and(slabGalleryOf('crystal-beige-marble'))->toBe([]);
});

it('skips an archived stone', function (): void {
    $stone = Stone::query()->where('slug', 'picasso')->sole();
    $stone->images()->delete();
    $stone->delete();

    slabPhotosMigration()->up();

    expect($stone->images()->count())->toBe(0);
});
