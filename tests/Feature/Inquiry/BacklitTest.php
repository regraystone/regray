<?php

use App\Enums\CatalogList;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\Stone;
use App\Models\StoneType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Backlit: a stone type whose stones can be lit from behind (Onyx, Patagonia
 * Quartzite), and the services that ask it of them on the Inquire page.
 */

beforeEach(function (): void {
    Storage::fake(config('inquiry.disk'));
    seedInquiryCatalog();
    $this->client = inquiryClient();
});

/** An active stone of this type. */
function stoneOfType(string $type): string
{
    return Stone::query()->active()->whereHas('type', fn ($types) => $types->where('slug', $type))->orderBy('id')->firstOrFail()->slug;
}

/** @param  list<array<string, mixed>>  $projects */
function postBacklitInquiry(mixed $test, array $projects): TestResponse
{
    return $test->actingAs($test->client)->post(route('quote.inquire.store'), clientInquiryInput($projects));
}

describe('the seeded catalogue', function (): void {
    it('lets only Onyx and Patagonia Quartzite be backlit', function (): void {
        expect(StoneType::query()->where('is_backlit', true)->orderBy('slug')->pluck('slug')->all())
            ->toBe(['onyx', 'patagonia-quartzite']);
    });

    it('asks it under every service but Installation Only', function (): void {
        expect(Service::query()->where('offers_backlit', false)->pluck('slug')->all())->toBe(['installation-only'])
            ->and(Service::query()->where('offers_backlit', true)->count())->toBe(Service::query()->count() - 1);
    });

    it('gives a database already in use the same values', function (): void {
        $migration = require database_path('migrations/2026_11_29_000001_add_backlit.php');
        $migration->down();
        $migration->up();

        expect(StoneType::query()->where('is_backlit', true)->orderBy('slug')->pluck('slug')->all())->toBe(['onyx', 'patagonia-quartzite'])
            ->and(Service::query()->where('offers_backlit', false)->pluck('slug')->all())->toBe(['installation-only']);
    });
});

describe('an inquiry', function (): void {
    it('keeps whether a stone that can be backlit is, and no answer for one that cannot', function (): void {
        $onyx = stoneOfType('onyx');
        $marble = stoneOfType('marble');

        postBacklitInquiry($this, [inquiryProjectInput(['stones' => [
            inquiryStoneRow('slab-supply-only', ['stoneId' => $onyx, 'backlit' => '1']),
            inquiryStoneRow('slab-supply-only', ['stoneId' => $marble, 'backlit' => '1']),
        ]])])->assertSessionHasNoErrors();

        $rows = Inquiry::query()->sole()->stones()->with('stone')->orderBy('sort_order')->get();

        expect($rows->map(fn ($row): array => [$row->stone->slug, $row->is_backlit])->all())
            ->toBe([[$onyx, true], [$marble, null]]);
    });

    it('reads a stone that can be backlit, left unanswered, as not backlit', function (): void {
        postBacklitInquiry($this, [inquiryProjectInput(['stones' => [
            inquiryStoneRow('slab-supply-only', ['stoneId' => stoneOfType('onyx')]),
        ]])])->assertSessionHasNoErrors();

        expect(Inquiry::query()->sole()->stones()->sole()->is_backlit)->toBeFalse();
    });

    it('keeps one stone backlit and not as two rows', function (): void {
        $row = inquiryStoneRow('slab-supply-only', ['stoneId' => stoneOfType('onyx')]);

        postBacklitInquiry($this, [inquiryProjectInput(['stones' => [[...$row, 'backlit' => '1'], [...$row, 'backlit' => '0']]])])
            ->assertSessionHasNoErrors();

        expect(Inquiry::query()->sole()->stones()->orderBy('sort_order')->pluck('is_backlit')->all())->toBe([true, false]);
    });

    it('refuses an answer where the service does not ask it', function (): void {
        Service::query()->where('slug', 'slab-supply-only')->update(['offers_backlit' => false]);

        postBacklitInquiry($this, [inquiryProjectInput(['stones' => [
            inquiryStoneRow('slab-supply-only', ['stoneId' => stoneOfType('onyx'), 'backlit' => '1']),
        ]])])->assertSessionHasErrors(['projects.0.stones.0.backlit' => 'This service does not ask whether a stone is backlit.']);
    });

    it('asks it under an application only where both offer it', function (): void {
        Service::query()->where('slug', 'wall-cladding')->update(['offers_backlit' => false]);
        $row = inquiryStoneRow('wall-cladding', ['stoneId' => stoneOfType('onyx'), 'backlit' => '1']);

        postBacklitInquiry($this, [inquiryProjectInput(['serviceId' => 'wall-cladding', 'stones' => [$row]])])
            ->assertSessionHasErrors('projects.0.stones.0.backlit');

        Service::query()->where('slug', 'wall-cladding')->update(['offers_backlit' => true]);

        postBacklitInquiry($this, [inquiryProjectInput(['serviceId' => 'wall-cladding', 'stones' => [$row]])])
            ->assertSessionHasNoErrors();

        expect(Inquiry::query()->sole()->stones()->sole()->is_backlit)->toBeTrue();
    });

    it('says a backlit stone on the inquiry page, after the service\'s own answers', function (): void {
        postBacklitInquiry($this, [inquiryProjectInput(['stones' => [
            inquiryStoneRow('slab-supply-only', ['stoneId' => stoneOfType('onyx'), 'backlit' => '1']),
        ]])])->assertSessionHasNoErrors();

        $stone = $this->actingAs($this->client)->get(route('quote.show', Inquiry::query()->sole()->reference))
            ->viewData('page')['props']['inquiry']['project']['stones'][0];

        expect($stone['backlit'])->toBeTrue()
            ->and(end($stone['details']))->toBe(['label' => 'Backlit', 'value' => 'Yes']);
    });
});

describe('the admin', function (): void {
    beforeEach(function (): void {
        $this->admin = User::factory()->role(Role::Admin)->create();
    });

    it('turns backlit on and off for a stone type, and keeps it when the form leaves it out', function (): void {
        $type = StoneType::query()->where('slug', 'marble')->sole();
        $form = ['name' => $type->name, 'slug' => $type->slug, 'description' => $type->description, 'is_active' => '1'];

        $this->actingAs($this->admin)->put('/dashboard/'.CatalogList::StoneTypes->section().'/'.CatalogList::StoneTypes->value.'/'.$type->id, [...$form, 'is_backlit' => '1'])->assertSessionHasNoErrors();
        expect($type->fresh()->is_backlit)->toBeTrue();

        $this->actingAs($this->admin)->put('/dashboard/'.CatalogList::StoneTypes->section().'/'.CatalogList::StoneTypes->value.'/'.$type->id, $form)->assertSessionHasNoErrors();
        expect($type->fresh()->is_backlit)->toBeTrue();

        $this->actingAs($this->admin)->put('/dashboard/'.CatalogList::StoneTypes->section().'/'.CatalogList::StoneTypes->value.'/'.$type->id, [...$form, 'is_backlit' => '0'])->assertSessionHasNoErrors();
        expect($type->fresh()->is_backlit)->toBeFalse();
    });

    it('turns backlit on and off for a service, and never for one with no stones', function (): void {
        $service = Service::query()->where('slug', 'flooring')->sole();
        $form = serviceForm(['name' => $service->name, 'is_application' => true]);

        $this->actingAs($this->admin)->put(route('dashboard.services.update', $service->id), [...$form, 'offers_backlit' => false])->assertSessionHasNoErrors();
        expect($service->fresh()->offers_backlit)->toBeFalse();

        $this->actingAs($this->admin)->put(route('dashboard.services.update', $service->id), [...$form, 'offers_backlit' => true])->assertSessionHasNoErrors();
        expect($service->fresh()->offers_backlit)->toBeTrue();

        $this->actingAs($this->admin)->put(route('dashboard.services.update', $service->id), [
            ...$form, 'requires_stones' => false, 'stone_type_ids' => [], 'questions' => [], 'offers_backlit' => true,
        ])->assertSessionHasNoErrors();
        expect($service->fresh()->offers_backlit)->toBeFalse();
    });
});
