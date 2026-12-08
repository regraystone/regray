<?php

use App\Http\Controllers\Guest\LandingController;
use App\Models\Brand;
use App\Models\Showcase;
use Database\Seeders\BrandSeeder;
use Database\Seeders\ShowcaseCategorySeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StoneSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed([
        BrandSeeder::class,
        StoneSeeder::class,
        ShowcaseCategorySeeder::class,
        ShowcaseSeeder::class,
    ]);
});

test('a guest sees Our projects: the latest six published showcases, newest first', function (): void {
    expect(Showcase::query()->published()->count())->toBeGreaterThan(LandingController::PROJECTS);

    // An unpublished one is left out, and the next takes its place.
    Showcase::query()->where('slug', 'ayala-land')->update(['is_published' => false]);
    makeShowcase(['slug' => 'kitchen-in-alabang', 'completed_year' => 2020]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('landing')
            ->has('showcases', LandingController::PROJECTS)
            // Completed 2026, the latest added of that year first.
            ->where('showcases', fn ($showcases): bool => collect($showcases)->take(3)->pluck('slug')->all() === ['core-wellness-hub', 'cedo-wellness', 'perfect-b'])
            ->has('showcases.0', fn (Assert $showcase) => $showcase
                ->where('name', 'CORE+ Wellness Hub')
                ->where('location', 'Rockwell, Makati City')
                ->where('completedYear', 2026)
                ->where('thumbnail', fn (string $url): bool => str_ends_with($url, 'projects/44ca5328dbe42d9302547abdecbdf7cc.jpg'))
                ->etc())
            ->where('showcases', fn ($showcases): bool => collect($showcases)->doesntContain('slug', 'ayala-land')));
});

test('a guest sees no Our projects while none is published', function (): void {
    Showcase::query()->update(['is_published' => false]);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->has('showcases', 0));
});

test('a guest sees the active brands with what each one makes', function (): void {
    Brand::query()->where('slug', 'res-italia')->update(['is_active' => false]);
    Brand::query()->where('slug', 'faer')->update(['description' => null]);
    $faer = Brand::query()->where('slug', 'faer')->firstOrFail();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('brands', Brand::query()->where('is_active', true)->count())
            ->where('brands.0.slug', 'regray-stone')
            ->where('brands', fn ($brands): bool => collect($brands)->doesntContain('slug', 'res-italia'))
            // A brand with no description shows its tagline instead.
            ->where('brands', fn ($brands): bool => collect($brands)->firstWhere('slug', 'faer')['description'] === $faer->tagline)
            ->has('brands.0', fn (Assert $brand) => $brand
                ->hasAll(['slug', 'name', 'description', 'logo', 'thumbnail'])));
});
