<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Showcase;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ShowcaseCategorySeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StoneSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role as RoleModel;

/*
 * Home's Our Projects: the published projects, newest first, for an account
 * that may open a project's page.
 */

beforeEach(function (): void {
    $this->seed([
        RolePermissionSeeder::class,
        StoneSeeder::class,
        ShowcaseCategorySeeder::class,
        ShowcaseSeeder::class,
    ]);
});

test('a client sees the published projects on Home, newest first, without drafts', function (): void {
    Showcase::query()->where('slug', 'ginza-one')->update(['is_published' => false]);
    $expected = Showcase::query()->published()->orderByDesc('completed_year')->orderByDesc('id')->pluck('slug')->all();

    $this->actingAs(User::factory()->role(Role::Client)->create())
        ->get(route('home.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->where('showcases', fn ($showcases): bool => collect($showcases)->pluck('slug')->all() === $expected)
            ->has('showcases.0', fn (Assert $showcase) => $showcase
                ->hasAll(['slug', 'name', 'location', 'completedYear', 'thumbnail'])));

    expect($expected)->not->toContain('ginza-one')->not->toBeEmpty();
});

test('an account that may not open projects gets none on Home', function (): void {
    $role = RoleModel::create(['name' => 'home-only', 'guard_name' => RolePermissionSeeder::GUARD]);
    $role->givePermissionTo(Permission::HomeView->value);

    $this->actingAs(User::factory()->role($role->name)->create())
        ->get(route('home.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('showcases', []));
});
