<?php

use App\Enums\Role;
use App\Models\Furniture;
use App\Models\SavedFolder;
use App\Models\Stone;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->client = User::factory()->role(Role::Client)->create();
    $this->stone = Stone::factory()->create(['slug' => 'bellagio-amber', 'thumbnail_path' => 'stones/bellagio.jpg']);
    $this->piece = Furniture::factory()->create(['slug' => 'oval-dining-table', 'thumbnail_path' => 'furniture/oval.jpg']);
});

test('a client makes a folder from the Save to sheet with the piece in it, which saves the piece too', function (): void {
    $this->actingAs($this->client)
        ->postJson(route('saved.folders.store'), ['name' => '  Living   room ', 'kind' => 'stone', 'slug' => 'bellagio-amber'])
        ->assertCreated()
        ->assertJsonPath('folder.name', 'Living room')
        ->assertJsonPath('folders.0.name', 'Living room')
        ->assertJsonPath('folders.0.count', 1)
        ->assertJsonPath('folders.0.hasPiece', true)
        ->assertJsonCount(1, 'folders.0.covers');

    expect($this->client->savedStones()->pluck('slug')->all())->toBe(['bellagio-amber']);
});

test('the sheet lists the folders newest first, and which hold the piece', function (): void {
    $kitchen = SavedFolder::factory()->for($this->client)->create(['name' => 'Kitchen']);
    SavedFolder::factory()->for($this->client)->create(['name' => 'Garden']);
    SavedFolder::factory()->create(['name' => 'Someone else’s']);

    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $kitchen), ['kind' => 'furniture', 'slug' => 'oval-dining-table'])->assertOk();

    $this->actingAs($this->client)
        ->getJson(route('saved.folders.index', ['kind' => 'furniture', 'slug' => 'oval-dining-table']))
        ->assertOk()
        ->assertJsonCount(2, 'folders')
        ->assertJsonPath('folders.0.name', 'Garden')
        ->assertJsonPath('folders.0.hasPiece', false)
        ->assertJsonPath('folders.1.name', 'Kitchen')
        ->assertJsonPath('folders.1.hasPiece', true);

    // A stone of the same slug is not the piece.
    $this->actingAs($this->client)
        ->getJson(route('saved.folders.index', ['kind' => 'stone', 'slug' => 'oval-dining-table']))
        ->assertJsonPath('folders.1.hasPiece', false);
});

test('taking a piece out of a folder keeps it saved; unsaving it takes it out of every folder', function (): void {
    $kitchen = SavedFolder::factory()->for($this->client)->create();
    $garden = SavedFolder::factory()->for($this->client)->create();

    foreach ([$kitchen, $garden] as $folder) {
        $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => 'stone', 'slug' => 'bellagio-amber'])->assertOk();
    }

    $this->actingAs($this->client)->deleteJson(route('saved.folders.pieces.destroy', $kitchen), ['kind' => 'stone', 'slug' => 'bellagio-amber'])->assertOk();

    expect($kitchen->stones()->count())->toBe(0)
        ->and($garden->stones()->count())->toBe(1)
        ->and($this->client->savedStones()->count())->toBe(1);

    $this->actingAs($this->client)->delete(route('saved.destroy', ['stone' => 'bellagio-amber']))->assertRedirect();

    expect($garden->stones()->count())->toBe(0);
});

test('a folder name must be given and not repeat another of the client’s, whatever its capitals', function (): void {
    SavedFolder::factory()->for($this->client)->create(['name' => 'Kitchen']);
    SavedFolder::factory()->create(['name' => 'Garden']);

    $this->actingAs($this->client)->postJson(route('saved.folders.store'), ['name' => ' '])->assertJsonValidationErrors(['name' => 'Give the board a name.']);
    $this->actingAs($this->client)->postJson(route('saved.folders.store'), ['name' => 'KITCHEN'])->assertJsonValidationErrors(['name' => 'You already have a board called "KITCHEN".']);
    // Another client's folder name is free.
    $this->actingAs($this->client)->postJson(route('saved.folders.store'), ['name' => 'Garden'])->assertCreated();
});

test('a client renames and deletes their folder; its pieces stay saved', function (): void {
    $folder = SavedFolder::factory()->for($this->client)->create(['name' => 'Kitchen']);
    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => 'stone', 'slug' => 'bellagio-amber']);

    $this->actingAs($this->client)->patch(route('saved.folders.update', $folder), ['name' => 'Main kitchen'])->assertRedirect();
    expect($folder->fresh()->name)->toBe('Main kitchen');

    $this->actingAs($this->client)->delete(route('saved.folders.destroy', $folder))->assertRedirect(route('saved.index', ['view' => 'boards']));

    expect(SavedFolder::query()->count())->toBe(0)
        ->and($this->client->savedStones()->count())->toBe(1);
});

test('the folder page lists its active pieces', function (): void {
    $folder = SavedFolder::factory()->for($this->client)->create(['name' => 'Kitchen']);
    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => 'stone', 'slug' => 'bellagio-amber']);
    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => 'furniture', 'slug' => 'oval-dining-table']);
    $this->piece->update(['is_active' => false]);

    $this->actingAs($this->client)->get(route('saved.folders.show', $folder))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('saved-folder')
            ->where('folder.name', 'Kitchen')
            ->has('folderStones.data', 1)
            ->where('folderStones.data.0.slug', 'bellagio-amber')
            ->has('folderFurniture.data', 0));
});

test('another client’s folder is not found', function (): void {
    $folder = SavedFolder::factory()->create();

    $this->actingAs($this->client)->get(route('saved.folders.show', $folder))->assertNotFound();
    $this->actingAs($this->client)->patch(route('saved.folders.update', $folder), ['name' => 'Mine'])->assertNotFound();
    $this->actingAs($this->client)->delete(route('saved.folders.destroy', $folder))->assertNotFound();
    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => 'stone', 'slug' => 'bellagio-amber'])->assertNotFound();

    expect($folder->fresh())->not->toBeNull()
        ->and($folder->stones()->count())->toBe(0);
});

test('an unknown or inactive piece cannot go in a folder', function (string $kind, string $slug): void {
    $this->piece->update(['is_active' => false]);
    $folder = SavedFolder::factory()->for($this->client)->create();

    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => $kind, 'slug' => $slug])->assertNotFound();
})->with([['stone', 'no-such-stone'], ['furniture', 'oval-dining-table']]);

test('staff without saved.manage have no folders', function (): void {
    $this->actingAs(User::factory()->role(Role::Technical)->create())
        ->postJson(route('saved.folders.store'), ['name' => 'Kitchen'])
        ->assertForbidden();
});

test('the saved page shows the client’s own folders with their covers', function (): void {
    $folder = SavedFolder::factory()->for($this->client)->create(['name' => 'Kitchen']);
    SavedFolder::factory()->create(['name' => 'Someone else’s']);
    $this->actingAs($this->client)->putJson(route('saved.folders.pieces.store', $folder), ['kind' => 'furniture', 'slug' => 'oval-dining-table']);

    $this->actingAs($this->client)->get(route('saved.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('saved')
            ->has('folders', 1)
            ->where('folders.0.name', 'Kitchen')
            ->where('folders.0.count', 1)
            ->has('folders.0.covers', 1));
});
