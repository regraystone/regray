<?php

use App\Models\Brand;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Faer Ambienti, archived on production by mistake, is brought back by the
 * migration; Reform, archived on purpose, stays archived.
 */
beforeEach(function (): void {
    seedInquiryCatalog();
    $this->faer = Brand::query()->where('slug', 'faer')->sole();
    $this->faer->forceFill(['archived_at' => now()])->save();
    $this->reform = Brand::factory()->create(['slug' => 'reform', 'name' => 'Reform', 'archived_at' => now()]);
    $this->migration = require database_path('migrations/2026_12_07_112321_restore_faer_brand.php');
});

test('brings Faer back to its page and the brand lists, and leaves Reform archived', function (): void {
    $this->get(route('brands.show', 'faer'))->assertNotFound();

    $this->migration->up();

    expect($this->faer->fresh()->archived_at)->toBeNull()
        ->and($this->reform->fresh()->archived_at)->not->toBeNull();
    $this->get(route('brands.show', 'faer'))->assertOk();
    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('brands', fn ($brands): bool => collect($brands)->contains('slug', 'faer')
            && collect($brands)->doesntContain('slug', 'reform')));
});

test('going back archives Faer again', function (): void {
    $this->migration->up();
    $this->migration->down();

    expect($this->faer->fresh()->archived_at)->not->toBeNull();
});
