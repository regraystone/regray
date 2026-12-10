<?php

use App\Models\Brand;
use App\Models\Furniture;
use App\Models\FurnitureType;
use App\Models\SavedFolder;
use App\Models\Stone;

/*
 * A saved folder's Request a quote opens Inquire with `?folder=`: each piece
 * of furniture with what its own Inquire picks and the folder's stones its
 * service offers; the stones no piece takes, for one more product; every
 * stone as the stone rows' cards. For the client's own folder only.
 */
beforeEach(function (): void {
    seedInquiryCatalog();
    $this->client = inquiryClient();
    $this->folder = SavedFolder::factory()->for($this->client)->create(['name' => 'Dream House']);
    $this->put = function (Furniture|string ...$pieces): void {
        foreach ($pieces as $piece) {
            $piece instanceof Furniture
                ? $this->folder->furniture()->attach($piece->id, ['created_at' => now()])
                : $this->folder->stones()->attach(Stone::query()->where('slug', $piece)->value('id'), ['created_at' => now()]);
        }
    };
    $this->fits = offeredStoneSlug('dining-tables');
    $this->misfit = unofferedStoneSlug('dining-tables');
});

/** A table of this furniture type, of the Atelier brand. */
function folderTable(string $type, string $name): Furniture
{
    return Furniture::factory()
        ->for(Brand::query()->where('slug', 'atelier')->first() ?? Brand::factory()->create(['slug' => 'atelier']))
        ->create([
            'name' => $name,
            'furniture_type_id' => (FurnitureType::query()->where('slug', $type)->first() ?? FurnitureType::factory()->create(['slug' => $type]))->id,
        ]);
}

it('picks in each piece the folder\'s stones its service offers, and leaves the rest for a product of their own', function (): void {
    ($this->put)(folderTable('dining-tables', 'Oval Dining Table'), $this->fits, $this->misfit);

    $this->actingAs($this->client)
        ->get(route('quote.inquire', ['folder' => $this->folder->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('folder.name', 'Dream House')
            ->where('folder.furniture.0.name', 'Oval Dining Table')
            ->where('folder.furniture.0.prefill.service', 'dining-tables')
            ->where('folder.furniture.0.prefill.brand', 'atelier')
            ->where('folder.furniture.0.stones', [$this->fits])
            ->where('folder.looseStones', [$this->misfit])
            ->has('folder.stones', 2)
            // The stone rows' cards carry the slabs a row lists.
            ->has('folder.stones.0.sizes'));
});

it('picks a stone that fits two pieces in both, with nothing left over', function (): void {
    ($this->put)(folderTable('dining-tables', 'Oval Dining Table'), folderTable('center-side-tables', 'Round Center Table'), $this->fits);

    $this->actingAs($this->client)
        ->get(route('quote.inquire', ['folder' => $this->folder->id]))
        ->assertInertia(fn ($page) => $page
            ->where('folder.furniture.0.stones', [$this->fits])
            ->where('folder.furniture.1.prefill.service', 'center-tables')
            ->where('folder.furniture.1.stones', [$this->fits])
            ->where('folder.looseStones', []));
});

it('puts every stone of a folder without furniture in the one product', function (): void {
    ($this->put)($this->fits, $this->misfit);

    $this->actingAs($this->client)
        ->get(route('quote.inquire', ['folder' => $this->folder->id]))
        ->assertInertia(fn ($page) => $page
            ->has('folder.furniture', 0)
            ->where('folder.looseStones', fn ($loose): bool => collect($loose)->sort()->values()->all() === collect([$this->fits, $this->misfit])->sort()->values()->all()));
});

it('leaves out a piece no longer shown, so its stones are left for a product of their own', function (): void {
    $table = folderTable('dining-tables', 'Oval Dining Table');
    ($this->put)($table, $this->fits);
    $table->update(['is_active' => false]);

    $this->actingAs($this->client)
        ->get(route('quote.inquire', ['folder' => $this->folder->id]))
        ->assertInertia(fn ($page) => $page
            ->has('folder.furniture', 0)
            ->where('folder.looseStones', [$this->fits]));
});

it('fills nothing for another client\'s folder, an unknown one or none', function (mixed $folder): void {
    ($this->put)($this->fits);
    $theirs = SavedFolder::factory()->create();
    $theirs->stones()->attach(Stone::query()->where('slug', $this->fits)->value('id'), ['created_at' => now()]);

    $this->actingAs($this->client)
        ->get(route('quote.inquire', ['folder' => $folder === 'theirs' ? $theirs->id : $folder]))
        ->assertInertia(fn ($page) => $page->where('folder', null));
})->with(['theirs', 99999, 'abc', null]);
