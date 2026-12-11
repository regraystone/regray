<?php

use App\Enums\PropertyType;
use App\Models\Inquiry;
use App\Models\Service;
use App\Notifications\InquiryReceivedNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Whether the project is residential or commercial, asked on the Inquire page
 * (step 2, What do you need?) and required there, of every service but the
 * furniture ones (`asks_property_type`).
 */

beforeEach(function (): void {
    Storage::fake(config('inquiry.disk'));
    seedInquiryCatalog();
    $this->client = inquiryClient();
});

/** @param  array<string, mixed>  $overrides */
function postPropertyInquiry(mixed $test, array $overrides = []): TestResponse
{
    return $test->actingAs($test->client)->post(route('quote.inquire.store'), clientInquiryInput([inquiryProjectInput($overrides)]));
}

it('keeps residential or commercial, for every service that asks it', function (string $service, string $answer): void {
    postPropertyInquiry($this, ['serviceId' => $service, 'propertyType' => $answer])->assertSessionHasNoErrors();

    expect(Inquiry::query()->sole()->property_type)->toBe(PropertyType::from($answer));
})->with([
    'slabs, residential' => ['slab-supply-only', 'residential'],
    'an application, commercial' => ['wall-cladding', 'commercial'],
    'installation only, commercial' => ['installation-only', 'commercial'],
]);

it('does not ask it of furniture, and keeps none even if one is sent', function (?string $answer): void {
    expect(Service::query()->where('asks_property_type', false)->pluck('slug')->sort()->values()->all())
        ->toBe(['center-tables', 'dining-tables', 'other-customized-furniture', 'side-tables']);

    postPropertyInquiry($this, ['serviceId' => 'dining-tables', 'propertyType' => $answer])->assertSessionHasNoErrors();

    expect(Inquiry::query()->sole()->property_type)->toBeNull();
})->with([
    'left out' => [null],
    'sent anyway' => ['residential'],
]);

it('asks it again of a service the admin switches it back on for', function (): void {
    Service::query()->where('slug', 'dining-tables')->update(['asks_property_type' => true]);

    postPropertyInquiry($this, ['serviceId' => 'dining-tables', 'propertyType' => null])
        ->assertSessionHasErrors(['propertyType' => 'Choose residential or commercial.']);
});

it('asks for it before an inquiry is sent', function (?string $answer): void {
    postPropertyInquiry($this, ['propertyType' => $answer])
        ->assertSessionHasErrors(['propertyType' => 'Choose residential or commercial.']);

    expect(Inquiry::query()->count())->toBe(0);
})->with([
    'left out' => [null],
    'something else' => ['industrial'],
]);

it('says it on the inquiry page, and nothing on one sent before it was asked', function (): void {
    postPropertyInquiry($this, ['propertyType' => 'commercial'])->assertSessionHasNoErrors();
    $inquiry = Inquiry::query()->sole();

    $this->actingAs($this->client)->get(route('quote.show', $inquiry->reference))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry.site.propertyType', 'Commercial'));

    $inquiry->forceFill(['property_type' => null])->save();

    $this->actingAs($this->client)->get(route('quote.show', $inquiry->reference))
        ->assertInertia(fn (Assert $page) => $page->where('inquiry.site.propertyType', null));
});

it('says it in the confirmation email', function (): void {
    postPropertyInquiry($this, ['propertyType' => 'residential'])->assertSessionHasNoErrors();

    $body = (string) (new InquiryReceivedNotification(Inquiry::query()->sole()))->toMail($this->client)->render();

    expect($body)->toContain('Project type: Residential');
});

it('fills it in on Edit and keeps a change to it', function (): void {
    postPropertyInquiry($this, ['propertyType' => 'residential'])->assertSessionHasNoErrors();
    $inquiry = Inquiry::query()->with('files')->sole();

    $this->actingAs($this->client)->get(route('quote.edit', $inquiry->reference))
        ->assertInertia(fn (Assert $page) => $page->where('site.propertyType', 'residential'));

    $edit = inquiryProjectInput([
        'id' => $inquiry->projects()->value('id'),
        'name' => $inquiry->name,
        'keepFileIds' => [],
        'propertyType' => 'commercial',
    ]);
    unset($edit['address']);

    $this->actingAs($this->client)
        ->patch(route('quote.update', $inquiry->reference), inquiryBody(['projects' => [[...$edit, 'keepAddress' => '1']]]))
        ->assertSessionHasNoErrors();

    expect($inquiry->fresh()->property_type)->toBe(PropertyType::Commercial);
});

it('holds the column to the two answers', function (): void {
    postPropertyInquiry($this)->assertSessionHasNoErrors();

    expect(fn () => DB::table('inquiries')->update(['property_type' => 'industrial']))
        ->toThrow(QueryException::class);
});
