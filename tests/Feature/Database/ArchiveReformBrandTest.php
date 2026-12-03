<?php

use App\Models\Brand;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Reform is no longer one of Regray's brands: the migration archives it, so it
 * leaves every brand list, while an inquiry that chose it still reads it.
 */
beforeEach(function (): void {
    seedInquiryCatalog();
    $this->reform = Brand::factory()->create(['slug' => 'reform', 'name' => 'Reform']);
    $this->migration = require database_path('migrations/2026_12_03_160200_archive_reform_brand.php');
});

test('archives Reform, which leaves the brand lists, and going back restores it', function (): void {
    $this->migration->up();

    expect($this->reform->fresh()->archived_at)->not->toBeNull();
    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('brands', fn ($brands): bool => collect($brands)->doesntContain('slug', 'reform')));

    $this->migration->down();

    expect($this->reform->fresh()->archived_at)->toBeNull();
});

test('an inquiry that chose Reform still shows it', function (): void {
    $inquiry = makeInquiry(inquiryClient());
    $inquiry->brands()->attach($this->reform);

    $this->migration->up();

    expect($inquiry->fresh()->brands->pluck('slug')->all())->toContain('reform');
});
