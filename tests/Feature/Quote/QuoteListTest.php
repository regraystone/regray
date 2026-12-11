<?php

use App\Enums\InquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\PaymentStatus;
use App\Models\Brand;
use App\Models\Inquiry;
use App\Models\Stone;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    seedInquiryCatalog();
    $this->client = inquiryClient();
    $this->slugs = Stone::query()->orderBy('id')->limit(4)->pluck('slug')->all();
});

/** The references on the page, in the order shown. */
/** The client picked `$brandId` for the inquiry's (first) project. */
function pickBrand(Inquiry $inquiry, int $brandId): void
{
    $inquiry->projects()->firstOrFail()->brands()->attach($brandId, ['inquiry_id' => $inquiry->id]);
}

function listedReferences(mixed $response): array
{
    return collect($response->viewData('page')['props']['inquiries']['data'])->pluck('reference')->all();
}

/** The Quotations page's props for this query, as the client sees it. */
function quoteProps(mixed $test, array $query = []): array
{
    return $test->actingAs($test->client)->get(route('quote.index', $query))->assertOk()->viewData('page')['props'];
}

describe('whose inquiries', function (): void {
    it('lists only the signed-in client\'s own', function (): void {
        $other = inquiryClient();
        makeInquiry($this->client, attributes: ['reference' => 'INQ-A1']);
        makeInquiry($other, attributes: ['reference' => 'INQ-B1']);

        $response = $this->actingAs($this->client)->get(route('quote.index'))->assertOk();

        expect(listedReferences($response))->toBe(['INQ-A1']);
    });
});

describe('a card', function (): void {
    it('lists unique stones in the order picked, and the services', function (): void {
        [$a, $b] = $this->slugs;

        makeInquiry($this->client, ['name' => 'Kitchen', 'stones' => [$b, $a], 'service' => 'countertop-backsplash']);

        $card = $this->actingAs($this->client)->get(route('quote.index'))->viewData('page')['props']['inquiries']['data'][0];

        expect(collect($card['stones'])->pluck('slug')->all())->toBe([$b, $a])
            ->and(collect($card['services'])->pluck('id')->all())->toBe(['slab-supply-and-installation'])
            ->and(collect($card['services'])->pluck('name')->all())->toBe(['Slab Supply and Installation · Countertop and Backsplash'])
            ->and($card['title'])->toBe('Kitchen')
            ->and($card)->not->toHaveKey('projectCount')
            ->and($card['actions']['cancel'])->toBe(['visible' => true, 'enabled' => true]);
    });

    it('names the one service wanted, however many stones it has', function (): void {
        makeInquiry($this->client, ['stones' => $this->slugs, 'service' => 'dining-tables']);

        $card = $this->actingAs($this->client)->get(route('quote.index'))->viewData('page')['props']['inquiries']['data'][0];

        expect(array_column($card['services'], 'name', 'id'))->toBe(['dining-tables' => 'Dining Tables']);
    });

    it('carries the payment status only once the client has approved the quotation', function (InquiryStatus $status, ?string $payment, ?string $shown = null): void {
        makeInquiry($this->client, attributes: ['status' => $status]);

        $card = $this->actingAs($this->client)->get(route('quote.index'))->viewData('page')['props']['inquiries']['data'][0];

        expect($card['status'])->toBe($shown ?? $status->value)
            ->and($card['paymentStatus'])->toBe($payment);
    })->with([
        'pending' => [InquiryStatus::Pending, null],
        'negotiation' => [InquiryStatus::Negotiation, null],
        'sales on hold' => [InquiryStatus::OnHold, null],
        'cancelled' => [InquiryStatus::Cancelled, null],
        'quoted' => [InquiryStatus::Quoted, null],
        'sales won, shown as quoted' => [InquiryStatus::Won, 'awaiting', 'quoted'],
        'closed' => [InquiryStatus::Closed, 'awaiting'],
    ]);

    it('carries two statuses once approved: the display status and the payment status', function (): void {
        makeInquiry($this->client, attributes: ['status' => InquiryStatus::Production, 'payment_status' => PaymentStatus::Partial]);

        $card = $this->actingAs($this->client)->get(route('quote.index'))->viewData('page')['props']['inquiries']['data'][0];

        expect($card['status'])->toBe('production')
            ->and($card['paymentStatus'])->toBe('partial')
            ->and($card)->not->toHaveKeys(['marketingStatus', 'salesStatus', 'processStatus', 'lead', 'leadStatus']);
    });

    it('costs the same number of queries for ten inquiries as for two', function (): void {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->client)->get(route('quote.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        foreach (range(1, 2) as $_) {
            makeInquiry($this->client, ['stones' => array_slice($this->slugs, 0, 2)], ['status' => InquiryStatus::Production]);
        }
        $count(); // Warm anything cached on the first request.
        $two = $count();

        foreach (range(1, 8) as $_) {
            makeInquiry($this->client, ['stones' => array_slice($this->slugs, 2, 2)], ['status' => InquiryStatus::Production]);
        }

        expect($count())->toBe($two);
    });

    it('carries nothing a client should not see', function (): void {
        makeInquiry($this->client);

        $response = $this->actingAs($this->client)->get(route('quote.index'));

        $response->assertInertia(fn ($page) => $page
            ->has('inquiries.data.0', fn ($card) => $card
                ->hasAll(['reference', 'status', 'stage', 'paymentStatus', 'createdAt', 'title', 'brands', 'actions'])
                ->has('stones.0', fn ($stone) => $stone->hasAll(['slug', 'name', 'thumbnail']))
                ->has('services.0', fn ($service) => $service->hasAll(['id', 'name'])))
            ->etc());

        $json = json_encode($response->viewData('page')['props']['inquiries']);

        foreach (['client_id', 'changed_by', 'handler', 'thumbnail_path', 'inquiries/', 'uploaded_by', 'sha256'] as $forbidden) {
            expect($json)->not->toContain($forbidden);
        }
    });
});

describe('search', function (): void {
    it('matches the reference, the project name or a stone name, trimmed', function (): void {
        [$a, $b] = $this->slugs;
        makeInquiry($this->client, ['name' => 'Rooftop lounge', 'stones' => [$a]], ['reference' => 'INQ-7001']);
        makeInquiry($this->client, ['name' => 'Bath', 'stones' => [$b]], ['reference' => 'INQ-8002']);
        $search = fn (string $term) => listedReferences($this->actingAs($this->client)->get(route('quote.index', ['search' => $term])));

        expect($search('7001'))->toBe(['INQ-7001'])
            ->and($search('  rooftop  '))->toBe(['INQ-7001'])
            ->and($search(Stone::query()->where('slug', $b)->value('name')))->toBe(['INQ-8002']);
    });

    it('treats % and _ as the characters they are', function (): void {
        makeInquiry($this->client, ['name' => '100% pure'], ['reference' => 'INQ-L1']);
        makeInquiry($this->client, ['name' => '100 pure'], ['reference' => 'INQ-L2']);
        makeInquiry($this->client, ['name' => 'a_b'], ['reference' => 'INQ-L3']);
        makeInquiry($this->client, ['name' => 'axb'], ['reference' => 'INQ-L4']);

        expect(listedReferences($this->actingAs($this->client)->get(route('quote.index', ['search' => '100%']))))->toBe(['INQ-L1'])
            ->and(listedReferences($this->actingAs($this->client)->get(route('quote.index', ['search' => 'a_b']))))->toBe(['INQ-L3']);
    });

    it('never reaches another client\'s inquiry', function (): void {
        makeInquiry(inquiryClient(), ['name' => 'Secret villa'], ['reference' => 'INQ-X1']);

        expect(listedReferences($this->actingAs($this->client)->get(route('quote.index', ['search' => 'villa']))))->toBe([]);
    });
});

describe('status and sort', function (): void {
    it('filters by status tab', function (string $tab, array $expected): void {
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F1', 'status' => InquiryStatus::Pending]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F2', 'status' => InquiryStatus::SiteVisited]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F3', 'status' => InquiryStatus::Quoted]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F4', 'status' => InquiryStatus::Delayed]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F5', 'status' => InquiryStatus::Closed]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F6', 'status' => InquiryStatus::Cancelled]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-F7', 'lead' => makeLead($this->client), 'marketing_status' => LeadStatus::Lost]);

        $response = $this->actingAs($this->client)->get(route('quote.index', ['status' => $tab]));

        expect(listedReferences($response))->toEqualCanonicalizing($expected)
            ->and($response->viewData('page')['props']['filters']['status'])->toBe($tab);
    })->with([
        'pending' => ['pending', ['INQ-F1']],
        'in progress' => ['in_progress', ['INQ-F2', 'INQ-F3', 'INQ-F4']],
        'closed' => ['closed', ['INQ-F5']],
        'cancelled' => ['cancelled', ['INQ-F6', 'INQ-F7']],
    ]);

    it('lists by the Quotations tabs, a cancelled one under All only, and gives each card its tab', function (string $tab, array $expected): void {
        makeInquiry($this->client, attributes: ['reference' => 'INQ-T1', 'status' => InquiryStatus::Pending]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-T2', 'status' => InquiryStatus::SiteVisited]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-T3', 'status' => InquiryStatus::Quoted]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-T4', 'status' => InquiryStatus::Production, 'payment_status' => PaymentStatus::Partial]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-T5', 'status' => InquiryStatus::Closed]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-T6', 'status' => InquiryStatus::Cancelled]);

        $response = $this->actingAs($this->client)->get(route('quote.index', ['tab' => $tab]));
        $cards = collect($response->viewData('page')['props']['inquiries']['data']);

        expect($cards->pluck('reference')->all())->toEqualCanonicalizing($expected)
            ->and($response->viewData('page')['props']['filters']['tab'])->toBe($tab)
            ->and($cards->pluck('stage')->unique()->values()->all())->toBe($tab === 'all' ? $cards->pluck('stage')->unique()->values()->all() : [$tab]);
    })->with([
        'all' => ['all', ['INQ-T1', 'INQ-T2', 'INQ-T3', 'INQ-T4', 'INQ-T5', 'INQ-T6']],
        'pending' => ['pending', ['INQ-T1', 'INQ-T2']],
        'quoted' => ['quoted', ['INQ-T3']],
        'accepted' => ['accepted', ['INQ-T4', 'INQ-T5']],
    ]);

    it('gives a cancelled inquiry no tab', function (): void {
        makeInquiry($this->client, attributes: ['status' => InquiryStatus::Cancelled]);

        $card = $this->actingAs($this->client)->get(route('quote.index'))->viewData('page')['props']['inquiries']['data'][0];

        expect($card['stage'])->toBeNull();
    });

    it('sorts newest first by default and oldest first on request, id breaking ties', function (): void {
        makeInquiry($this->client, attributes: ['reference' => 'INQ-O1', 'created_at' => now()->subDays(3)]);
        makeInquiry($this->client, attributes: ['reference' => 'INQ-O2', 'created_at' => now()->subDay()]);
        $tieA = makeInquiry($this->client, attributes: ['reference' => 'INQ-O3', 'created_at' => now()->subDay()]);

        expect(listedReferences($this->actingAs($this->client)->get(route('quote.index'))))->toBe(['INQ-O3', 'INQ-O2', 'INQ-O1'])
            ->and(listedReferences($this->actingAs($this->client)->get(route('quote.index', ['sort' => 'oldest']))))->toBe(['INQ-O1', 'INQ-O2', 'INQ-O3'])
            ->and($tieA->id)->toBeGreaterThan(0);
    });
});

describe('pages', function (): void {
    it('gives ten a page and says whether there are more', function (): void {
        foreach (range(1, 25) as $_) {
            makeInquiry($this->client);
        }

        $first = $this->actingAs($this->client)->get(route('quote.index'));
        $last = $this->actingAs($this->client)->get(route('quote.index', ['page' => 3]));

        expect($first->viewData('page')['props']['inquiries']['data'])->toHaveCount(10)
            ->and($first->viewData('page')['props']['hasMore'])->toBeTrue()
            ->and($last->viewData('page')['props']['inquiries']['data'])->toHaveCount(5)
            ->and($last->viewData('page')['props']['hasMore'])->toBeFalse();
    });
});

describe('bad query values', function (): void {
    it('fall back to the defaults instead of failing', function (): void {
        makeInquiry($this->client, attributes: ['reference' => 'INQ-D1', 'status' => InquiryStatus::Negotiation]);

        foreach ([
            ['status' => 'bogus'],
            ['status' => 'negotiation'],
            ['tab' => 'bogus'],
            ['tab' => 'cancelled'],
            ['sort' => 'sideways'],
            ['page' => 0],
            ['page' => -4],
            ['page' => 'abc'],
            ['search' => str_repeat('a', 101)],
            ['search' => ['x'], 'status' => ['pending']],
        ] as $query) {
            $response = $this->actingAs($this->client)->get(route('quote.index', $query))->assertOk();

            expect($response->viewData('page')['props']['filters'])->toBe(['search' => '', 'status' => 'all', 'tab' => 'all', 'sort' => 'newest'])
                ->and(listedReferences($response))->toBe(['INQ-D1']);
        }
    });
});

describe('per brand', function (): void {
    beforeEach(function (): void {
        // The seeded stones are all Regray Stone's: the second goes to another brand.
        $this->regray = Stone::query()->where('slug', $this->slugs[0])->firstOrFail()->brand;
        $this->other = Brand::factory()->create(['name' => 'Cucine Lube', 'slug' => 'cucine-lube', 'sort_order' => 99]);
        Stone::query()->where('slug', $this->slugs[1])->update(['brand_id' => $this->other->id]);
    });

    it('lists the brands with how many quotations and the latest, the most recent first', function (): void {
        makeInquiry($this->client, ['stones' => [$this->slugs[0]]], ['created_at' => now()->subDays(3)]);
        makeInquiry($this->client, ['stones' => [$this->slugs[1]]], ['created_at' => $lube = now()->subDays(2)->startOfSecond()]);
        makeInquiry($this->client, ['stones' => [$this->slugs[0]]], ['created_at' => $regray = now()->subDay()->startOfSecond()]);
        // Stones of both brands: under each.
        makeInquiry($this->client, ['stones' => [$this->slugs[0], $this->slugs[1]]], ['created_at' => now()->subDays(5)]);
        makeInquiry(inquiryClient(), ['stones' => [$this->slugs[1]]]);

        $props = quoteProps($this);

        expect($props['brands'])->toBe([
            ['slug' => $this->regray->slug, 'name' => $this->regray->name, 'count' => 3, 'latestAt' => $regray->toIso8601String()],
            ['slug' => 'cucine-lube', 'name' => 'Cucine Lube', 'count' => 2, 'latestAt' => $lube->toIso8601String()],
        ])->and($props['brand'])->toBeNull()
            ->and($props['returnTo'])->toBeNull();
    });

    it('puts one with no stones under the brands picked, and one with neither under No brand yet', function (): void {
        pickBrand(makeInquiry($this->client, ['stones' => []], ['reference' => 'INQ-PICK']), $this->other->id);
        makeInquiry($this->client, ['stones' => []], ['reference' => 'INQ-NONE']);

        expect(collect(quoteProps($this)['brands'])->map(fn (array $row): array => [$row['slug'], $row['count']])->all())
            ->toBe([['cucine-lube', 1], ['none', 1]]);

        $none = quoteProps($this, ['brand' => 'none']);

        expect(collect($none['inquiries']['data'])->pluck('reference')->all())->toBe(['INQ-NONE'])
            ->and($none['brand'])->toBe(['slug' => 'none', 'name' => 'No brand yet']);
    });

    it('opens one brand: its quotations alone, each naming its brands, with Back to the brands as they were left', function (): void {
        makeInquiry($this->client, ['stones' => [$this->slugs[0]]], ['reference' => 'INQ-REG']);
        makeInquiry($this->client, ['stones' => [$this->slugs[1]]], ['reference' => 'INQ-LUBE']);
        pickBrand(makeInquiry($this->client, ['stones' => []], ['reference' => 'INQ-PICKED']), $this->other->id);
        // Stones decide: a brand picked beside them is not where it goes.
        pickBrand(makeInquiry($this->client, ['stones' => [$this->slugs[0]]], ['reference' => 'INQ-REG2']), $this->other->id);

        $props = quoteProps($this, ['brand' => 'cucine-lube', 'tab' => 'pending', 'back' => '/dashboard/profile']);

        expect(collect($props['inquiries']['data'])->pluck('reference')->sort()->values()->all())->toBe(['INQ-LUBE', 'INQ-PICKED'])
            ->and(collect($props['inquiries']['data'])->firstWhere('reference', 'INQ-LUBE')['brands'])->toBe([['slug' => 'cucine-lube', 'name' => 'Cucine Lube']])
            ->and($props['brand'])->toBe(['slug' => 'cucine-lube', 'name' => 'Cucine Lube'])
            ->and($props['returnTo'])->toBe(route('quote.index', ['tab' => 'pending', 'back' => '/dashboard/profile'], false))
            // The brands stay every brand's, whichever is open (sent at the same time: by name).
            ->and(collect($props['brands'])->pluck('slug')->all())->toBe(['cucine-lube', $this->regray->slug]);
    });

    it('counts the brands under the tab and the search', function (): void {
        makeInquiry($this->client, ['name' => 'Kitchen', 'stones' => [$this->slugs[0]]]);
        makeInquiry($this->client, ['name' => 'Lobby', 'stones' => [$this->slugs[1]]]);
        makeInquiry($this->client, ['name' => 'Kitchen two', 'stones' => [$this->slugs[1]]], ['status' => InquiryStatus::Quoted]);

        expect(collect(quoteProps($this, ['search' => 'kitchen'])['brands'])->pluck('count', 'slug')->all())
            ->toBe(['cucine-lube' => 1, $this->regray->slug => 1])
            ->and(collect(quoteProps($this, ['tab' => 'quoted'])['brands'])->pluck('count', 'slug')->all())
            ->toBe(['cucine-lube' => 1]);
    });

    it('shows nothing for a brand it does not know', function (): void {
        makeInquiry($this->client, ['stones' => [$this->slugs[0]]]);

        $props = quoteProps($this, ['brand' => 'no-such-brand']);

        expect($props['brand'])->toBeNull()
            ->and($props['inquiries']['data'])->toBe([]);
    });
});
