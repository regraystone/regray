<?php

use App\Enums\BackJobScheduleStatus;
use App\Enums\InquiryStatus;
use App\Enums\InquiryStatusTrack;
use App\Enums\LeadStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;
use App\Models\Service;
use App\Models\Stone;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Insight (it was called Overview): each staff role's own summary over From–To. Known inquiries on
 * known days (the studio's clock), and what each person is credited with: a
 * sales rep the inquiries assigned to them, whoever clicked; a marketing user
 * the inquiries of the leads they hold.
 *
 * Today is 23 November 2026, so the default dates are 1–23 November and the
 * days before them 9–31 October.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Date::setTestNow(Date::parse('2026-11-23 10:00', 'Asia/Manila'));

    $this->admin = User::factory()->role(Role::Admin)->create(['name' => 'Admin']);
    $this->owner = User::factory()->role(Role::Owner)->create(['name' => 'Owner']);
    $this->ana = User::factory()->role(Role::Sales)->create(['name' => 'Ana']);
    $this->ben = User::factory()->role(Role::Sales)->create(['name' => 'Ben']);
    $this->client = inquiryClient();
});

/** A sales history row: `$by` moved it to `$to` at `$at`, Manila time. */
function overviewSalesMove(Inquiry $inquiry, SalesStatus $to, string $at, ?User $by = null): void
{
    InquiryStatusHistory::query()->create([
        'inquiry_id' => $inquiry->id,
        'track' => InquiryStatusTrack::Sales,
        'to_status' => $to->value,
        'changed_by' => $by?->id,
        'changed_at' => Date::parse($at, 'Asia/Manila'),
    ]);
}

/** An inquiry assigned to these reps, sales at `$status`, with these totals. */
function overviewDeal(User $client, array $reps, SalesStatus $status, ?string $contract = null, ?string $quoted = null): Inquiry
{
    $inquiry = makeInquiry($client, [], ['sales_status' => $status]);
    $inquiry->forceFill(['contract_total' => $contract, 'quoted_total' => $quoted ?? $contract])->save();
    assignInquiry($inquiry, ...$reps);

    return $inquiry;
}

/** The sales world: Ana's and Ben's deals in November and before. */
function overviewSalesWorld(object $test): void
{
    // Ana's: two won this month (one valued by its quote, not yet billed), one lost.
    overviewSalesMove(overviewDeal($test->client, [$test->ana], SalesStatus::Won, '100000'), SalesStatus::Won, '2026-11-05 09:00', $test->ana);
    overviewSalesMove(overviewDeal($test->client, [$test->ana], SalesStatus::Won, null, '50000'), SalesStatus::Won, '2026-11-10 09:00', $test->ana);
    overviewSalesMove(overviewDeal($test->client, [$test->ana], SalesStatus::Rejected, null, '9000'), SalesStatus::Rejected, '2026-11-12 09:00', $test->ana);
    // Won in October: the days before.
    overviewSalesMove(overviewDeal($test->client, [$test->ana], SalesStatus::Won, '30000'), SalesStatus::Won, '2026-10-20 09:00', $test->ana);
    // On both: Ben clicked Won, and it counts for each of them.
    overviewSalesMove(overviewDeal($test->client, [$test->ana, $test->ben], SalesStatus::Won, '20000'), SalesStatus::Won, '2026-11-15 09:00', $test->ben);
    // Ben's alone: Ana clicked Won while covering, and it is Ben's.
    overviewSalesMove(overviewDeal($test->client, [$test->ben], SalesStatus::Won, '40000'), SalesStatus::Won, '2026-11-06 09:00', $test->ana);
}

/** @return array<string, mixed> */
function overviewSection(object $page, string $kind): array
{
    return collect($page->viewData('page')['props']['sections'])->firstWhere('kind', $kind);
}

/** @return array<string, mixed> A section's figures by key. */
function overviewFigures(array $section): array
{
    return collect($section['figures'])->keyBy('key')->all();
}

it('covers the first of this month to today by default, against as many days before', function (): void {
    $this->actingAs($this->ana)->get(route('insight.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('insight')
            ->where('range', ['from' => '2026-11-01', 'to' => '2026-11-23', 'days' => 23, 'bucket' => 'day', 'previousFrom' => '2026-10-09', 'previousTo' => '2026-10-31'])
            ->where('today', '2026-11-23')
            ->where('showsDates', true)
            ->where('viewAs', null));
});

it('keeps To at today at the latest and From at To, and ignores a date that is not one', function (array $query, array $expected): void {
    $this->actingAs($this->ana)->get(route('insight.index', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->where('range.from', $expected[0])
            ->where('range.to', $expected[1]));
})->with([
    'a chosen span' => [['from' => '2026-10-01', 'to' => '2026-10-15'], ['2026-10-01', '2026-10-15']],
    'To in the future' => [['from' => '2026-11-10', 'to' => '2026-12-31'], ['2026-11-10', '2026-11-23']],
    'From after To' => [['from' => '2026-11-20', 'to' => '2026-11-05'], ['2026-11-05', '2026-11-05']],
    'not a date' => [['from' => '2026-02-31', 'to' => 'soon'], ['2026-11-01', '2026-11-23']],
]);

it('groups the trend by day up to a month, by week up to six months, then by month', function (string $from, string $bucket): void {
    $this->actingAs($this->ana)->get(route('insight.index', ['from' => $from, 'to' => '2026-11-23']))
        ->assertInertia(fn (Assert $page) => $page->where('range.bucket', $bucket));
})->with([
    ['2026-10-24', 'day'],
    ['2026-09-01', 'week'],
    ['2026-01-01', 'month'],
]);

it('credits a sales rep with the inquiries assigned to them, whoever clicked won', function (): void {
    overviewSalesWorld($this);

    $sales = overviewSection($this->actingAs($this->ana)->get(route('insight.index')), 'sales');
    $figures = overviewFigures($sales);

    expect($figures['won']['value'])->toBe(3)
        ->and($figures['won']['previous'])->toBe(1)
        // Billed contract totals, as on the Sales page; the deal not yet billed is beside them.
        ->and($figures['value']['value'])->toBe('120000.00')
        ->and($figures['value']['note'])->toBe('+ ₱50,000 quoted, not billed yet')
        ->and($figures['value']['previous'])->toBe('30000.00')
        ->and($figures['lost']['value'])->toBe(1)
        // won ÷ (won + lost)
        ->and($figures['closing']['value'])->toBe(75)
        ->and($figures['closing']['previous'])->toBe(100)
        // Within the dates: the results; the rest is the pipeline as of now.
        ->and(collect($sales['figures'])->where('dated', true)->pluck('key')->all())->toBe(['won', 'value', 'lost', 'closing'])
        ->and(collect(collect($sales['insights'])->firstWhere('kind', 'speed')['figures'])->pluck('key')->all())->toBe(['quote', 'close'])
        ->and(collect($sales['trend']['points'])->firstWhere('start', '2026-11-05'))->toMatchArray(['won' => 1, 'lost' => 0])
        ->and(collect($sales['trend']['points'])->firstWhere('start', '2026-11-12'))->toMatchArray(['won' => 0, 'lost' => 1]);

    $ben = overviewFigures(overviewSection($this->actingAs($this->ben)->get(route('insight.index')), 'sales'));

    expect($ben['won']['value'])->toBe(2)
        ->and($ben['value']['value'])->toBe('60000.00')
        ->and($ben['value']['note'])->toBeNull()
        ->and($ben['closing']['value'])->toBe(100);
});

it('counts only the chosen dates, and nothing decided shows as no closing %', function (): void {
    overviewSalesWorld($this);

    $figures = overviewFigures(overviewSection($this->actingAs($this->ana)->get(route('insight.index', ['from' => '2026-11-23', 'to' => '2026-11-23'])), 'sales'));

    expect($figures['won']['value'])->toBe(0)
        ->and($figures['closing']['value'])->toBeNull()
        ->and($figures['value']['value'])->toBe('0.00');
});

it('shows a sales rep\'s open deals by status as cards, and what is waiting on them', function (): void {
    $stale = overviewDeal($this->client, [$this->ana], SalesStatus::Quoted, null, '80000');
    $stale->forceFill(['sales_status_changed_at' => Date::parse('2026-11-10 09:00')])->save();
    $fresh = overviewDeal($this->client, [$this->ana], SalesStatus::Revision, null, '20000');
    $fresh->forceFill(['sales_status_changed_at' => Date::parse('2026-11-22 09:00')])->save();
    overviewDeal($this->client, [$this->ana], SalesStatus::Negotiation);
    overviewDeal($this->client, [$this->ana], SalesStatus::SiteVisited);
    // Decided, and Ben's: not in Ana's pipeline.
    overviewDeal($this->client, [$this->ana], SalesStatus::Won, '10000');
    overviewDeal($this->client, [$this->ben], SalesStatus::OnHold, null, '5000');

    $sales = overviewSection($this->actingAs($this->ana)->get(route('insight.index')), 'sales');
    $figures = overviewFigures($sales);
    $tasks = collect($sales['tasks'])->keyBy('key');

    expect($figures['quoted'])->toMatchArray(['value' => 2, 'dated' => false, 'group' => 'Your pipeline', 'note' => '₱100,000 quoted · 1 in revision', 'url' => route('inquiry.index', ['status' => 'quoted'])])
        ->and($figures['negotiation'])->toMatchArray(['value' => 1, 'note' => null])
        ->and($figures['onHold']['value'])->toBe(0)
        // Every open deal, site visited too, and what they were quoted.
        ->and($figures['openPipeline'])->toMatchArray(['value' => '100000.00', 'format' => 'money', 'note' => '4 open inquiries', 'emphasis' => true])
        ->and($sales)->not->toHaveKey('pipeline')
        ->and($tasks['staleQuotes']['count'])->toBe(1)
        ->and($tasks['staleQuotes']['items'][0]['title'])->toStartWith($stale->reference)
        // Won needs its job order, so there is no "won without one" to chase.
        ->and($tasks->has('jobOrder'))->toBeFalse()
        // A to-do with nothing in it is left out.
        ->and($tasks->has('confirm'))->toBeFalse()
        ->and($tasks->has('backJobs'))->toBeFalse();
});

it('tells a sales rep about the back jobs waiting on their scope or quote', function (): void {
    $coordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $closed = makeInquiry($this->client, attributes: ['status' => InquiryStatus::Closed]);
    $closed->forceFill(['coordinator_id' => $coordinator->id])->save();
    assignInquiry($closed, $this->ana);
    makeBackJob($closed, $coordinator);
    makeBackJob($closed, $coordinator, ['scope' => 'in_scope', 'scope_decided_at' => now()]);

    $tasks = collect(overviewSection($this->actingAs($this->ana)->get(route('insight.index')), 'sales')['tasks'])->keyBy('key');

    expect($tasks['backJobs'])->toMatchArray(['count' => 1, 'url' => route('backlog.index', ['status' => 'mine'])])
        ->and(collect(overviewSection($this->actingAs($this->ben)->get(route('insight.index')), 'sales')['tasks'])->pluck('key'))->not->toContain('backJobs');
});

it('credits a marketing user with the inquiries of the leads they hold', function (): void {
    $mia = User::factory()->role(Role::Marketing)->create(['name' => 'Mia']);
    $max = User::factory()->role(Role::Marketing)->create(['name' => 'Max']);
    $newLead = makeLead($this->client, $mia);
    $newLead->forceFill(['created_at' => Date::parse('2026-11-03 09:00')])->save();
    $oldLead = makeLead(inquiryClient(), $mia);
    $oldLead->forceFill(['created_at' => Date::parse('2026-10-15 09:00')])->save();
    $otherLead = makeLead(inquiryClient(), $max);

    // Won on the 4th, then won by sales: sold after handover.
    $sold = makeInquiry($this->client, [], ['lead' => $newLead, 'marketing_status' => LeadStatus::Won, 'sales_status' => SalesStatus::Won, 'created_at' => Date::parse('2026-11-03 10:00')]);
    $sold->forceFill(['marketing_status_changed_at' => Date::parse('2026-11-04 10:00'), 'contract_total' => '80000'])->save();
    overviewSalesMove($sold, SalesStatus::Won, '2026-11-10 09:00');
    // Lost a day after it came in.
    makeInquiry($this->client, [], ['lead' => $newLead, 'marketing_status' => LeadStatus::Lost, 'created_at' => Date::parse('2026-11-05 10:00')])
        ->forceFill(['marketing_status_changed_at' => Date::parse('2026-11-06 10:00')])->save();
    // Still waiting for Mia.
    makeInquiry($oldLead->client, [], ['lead' => $oldLead, 'created_at' => Date::parse('2026-11-20 10:00')]);
    // Max's.
    makeInquiry($otherLead->client, [], ['lead' => $otherLead, 'marketing_status' => LeadStatus::Won]);

    $marketing = overviewSection($this->actingAs($mia)->get(route('insight.index')), 'marketing');
    $figures = overviewFigures($marketing);

    expect($figures['newLeads']['value'])->toBe(1)
        ->and($figures['received']['value'])->toBe(3)
        ->and($figures['won']['value'])->toBe(1)
        ->and($figures['lost']['value'])->toBe(1)
        ->and($figures['closing']['value'])->toBe(50)
        ->and($figures['sold']['value'])->toBe(1)
        ->and($figures['sold']['note'])->toContain('80,000.00')
        ->and(collect(collect($marketing['insights'])->firstWhere('kind', 'speed')['figures'])->firstWhere('key', 'decide'))->toMatchArray(['value' => 24.0, 'format' => 'hours'])
        ->and($figures['idle'])->toMatchArray(['value' => 1, 'dated' => false, 'url' => route('leads.index', ['status' => 'idle'])])
        ->and($figures)->toHaveKeys(['assign', 'support'])
        ->and($figures)->not->toHaveKeys(['opened', 'hoursToDecide'])
        ->and(collect($marketing['tasks'])->firstWhere('key', 'idle')['count'])->toBe(1)
        ->and(collect($marketing['trend']['points'])->firstWhere('start', '2026-11-03')['newLeads'])->toBe(1);
});

it('gives the owner the studio\'s totals, counting a shared win once, and each person\'s row', function (): void {
    overviewSalesWorld($this);

    $page = $this->actingAs($this->owner)->get(route('insight.index'));
    $team = overviewSection($page, 'team');
    $figures = overviewFigures($team);

    expect(collect($page->viewData('page')['props']['sections'])->pluck('kind')->all())->toBe(['team'])
        ->and($figures['won']['value'])->toBe(4)
        ->and($figures['value']['value'])->toBe('160000.00')
        ->and($figures['value']['note'])->toBe('+ ₱50,000 quoted, not billed yet')
        // As of today, whatever the dates.
        ->and($figures['toCollect']['dated'])->toBeFalse()
        ->and($figures['won']['dated'])->toBeTrue()
        ->and($figures['closing']['value'])->toBe(80)
        ->and(collect($team['figures'])->where('dated', false)->pluck('key')->all())->toBe(['toCollect', 'openPipeline', 'activeJobs', 'overdue'])
        ->and(collect($team['salesTeam'])->keyBy('name')->map->won->all())->toBe(['Ana' => 3, 'Ben' => 2]);
});

it('shows each role its own sections, and technical no dates', function (Role $role, array $kinds, bool $dates): void {
    $user = User::factory()->role($role)->create();

    $this->actingAs($user)->get(route('insight.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections', fn ($sections): bool => collect($sections)->pluck('kind')->all() === $kinds)
            ->where('showsDates', $dates));
})->with([
    'admin' => [Role::Admin, ['admin', 'team'], true],
    'owner' => [Role::Owner, ['team'], true],
    'inspector' => [Role::Inspector, ['logistics'], true],
    'marketing' => [Role::Marketing, ['marketing'], true],
    'sales' => [Role::Sales, ['sales'], true],
    'accounting' => [Role::Accounting, ['accounting'], true],
    'logistics' => [Role::Logistics, ['logistics'], true],
    'service coordinator' => [Role::ServiceCoordinator, ['coordinator'], true],
    'technical' => [Role::Technical, ['technical'], false],
]);

it('gives the inspector and the whole logistics team every job, assigned or not, and no money', function (): void {
    $logistics = User::factory()->role(Role::Logistics)->create();
    $teammate = User::factory()->role(Role::Logistics)->create();
    $inspector = User::factory()->role(Role::Inspector)->create();
    assignInquiry(makeInquiry($this->client, [], ['sales_status' => SalesStatus::Won, 'process_status' => ProcessStatus::Production]), $logistics);
    makeInquiry($this->client, [], ['sales_status' => SalesStatus::Won, 'process_status' => ProcessStatus::Sourcing]);

    $jobs = fn (User $user): array => overviewSection($this->actingAs($user)->get(route('insight.index')), 'logistics');

    foreach ([$inspector, $logistics, $teammate] as $user) {
        expect(overviewFigures($jobs($user))['active']['value'])->toBe(2)
            ->and($jobs($user)['note'])->toBe('Every job, from the job order to completion.')
            ->and(collect($jobs($user)['figures'])->pluck('format')->all())->not->toContain('money');
    }

    // The inspector only reads: no back job waits on them.
    expect(overviewFigures($jobs($logistics)))->toHaveKeys(['completed', 'onTime', 'stuck', 'backJobs'])
        ->and(overviewFigures($jobs($inspector)))->not->toHaveKey('backJobs');
});

it('gives accounting what came in, what is owed, and the back jobs to be paid', function (): void {
    $accounting = User::factory()->role(Role::Accounting)->create();
    $paid = overviewDeal($this->client, [$this->ana], SalesStatus::Won, '50000');
    $paid->forceFill(['payment_status' => PaymentStatus::FullyPaid])->save();
    InquiryStatusHistory::query()->create(['inquiry_id' => $paid->id, 'track' => InquiryStatusTrack::Payment, 'to_status' => PaymentStatus::FullyPaid->value, 'changed_at' => Date::parse('2026-11-12 09:00', 'Asia/Manila')]);
    $owed = overviewDeal($this->client, [$this->ana], SalesStatus::Won, '80000');
    $owed->forceFill(['payment_status' => PaymentStatus::Awaiting])->save();

    $figures = overviewFigures(overviewSection($this->actingAs($accounting)->get(route('insight.index')), 'accounting'));

    expect($figures['fullyPaid'])->toMatchArray(['value' => 1, 'previous' => 0, 'dated' => true])
        ->and($figures['awaiting'])->toMatchArray(['value' => 1, 'note' => '₱80,000 billed', 'dated' => false])
        ->and($figures['toCollect']['emphasis'])->toBeTrue()
        ->and($figures)->toHaveKeys(['collected', 'refunded', 'partial', 'forRefund', 'backJobs']);
});

it('gives the admin the accounts and the catalogue, then the studio', function (): void {
    User::factory()->role(Role::Technical)->create(['is_active' => false]);
    User::factory()->role(Role::Client)->create(['archived_at' => now()]);
    User::factory()->role(Role::Client)->unverified()->create();
    $this->ana->forceFill(['last_seen_at' => now()->subDays(2)])->save();
    $this->ben->forceFill(['last_seen_at' => now()->subDays(10)])->save();
    // Joined before the dates.
    User::factory()->role(Role::Logistics)->create(['created_at' => Date::parse('2026-10-20 09:00')]);

    $admin = overviewSection($this->actingAs($this->admin)->get(route('insight.index')), 'admin');
    $figures = overviewFigures($admin);

    // Can sign in: the admin, the owner, Ana, Ben, the logistics member and two clients.
    expect($figures['canSignIn']['value'])->toBe(7)
        ->and($figures['clients']['value'])->toBe(2)
        ->and($figures['staff'])->toMatchArray(['value' => 5, 'note' => 'Across 4 roles.', 'group' => 'Accounts'])
        // Ana, and the admin reading this (TouchLastSeen); not Ben, ten days ago.
        ->and($figures['activeThisWeek']['value'])->toBe(2)
        ->and($figures['inactive']['value'])->toBe(2)
        ->and($figures['unverified']['value'])->toBe(1)
        // Opened within the dates: three clients; five staff, the one turned off too.
        ->and($figures['newClients']['value'])->toBe(3)
        ->and($figures['staffAdded'])->toMatchArray(['value' => 5, 'previous' => 1])
        ->and($figures['stones']['group'])->toBe('Catalogue')
        // Busiest role first; a role nobody can sign in with is left out.
        ->and($admin['staffByRole'][0])->toMatchArray(['status' => 'sales', 'count' => 2])
        ->and(collect($admin['staffByRole'])->pluck('status')->sort()->values()->all())->toBe(['admin', 'logistics', 'owner', 'sales']);
});

it('counts only the catalogue a client can see', function (): void {
    $count = fn (): array => overviewFigures(overviewSection($this->actingAs($this->admin)->get(route('insight.index')), 'admin'));
    $before = $count();

    Stone::query()->active()->firstOrFail()->forceFill(['is_active' => false])->save();
    Service::query()->notArchived()->where('is_active', true)->firstOrFail()->forceFill(['archived_at' => now()])->save();
    $after = $count();

    expect($before['stones']['value'])->toBeGreaterThan(0)
        ->and($after['stones']['value'])->toBe($before['stones']['value'] - 1)
        ->and($after['services']['value'])->toBe($before['services']['value'] - 1);
});

it('gives the service coordinator their own back jobs and what waits on them', function (): void {
    $coordinator = User::factory()->role(Role::ServiceCoordinator)->create(['name' => 'Cora']);
    $other = User::factory()->role(Role::ServiceCoordinator)->create();
    $logistics = User::factory()->role(Role::Logistics)->create();
    $project = function (User $coordinator): Inquiry {
        $closed = makeInquiry($this->client, attributes: ['status' => InquiryStatus::Closed]);
        $closed->forceFill(['coordinator_id' => $coordinator->id])->save();

        return $closed;
    };
    $mine = $project($coordinator);
    $taken = ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now(), 'logistics_id' => $logistics->id];

    makeBackJob($mine, $coordinator);
    makeBackJob($mine, $coordinator, ['scope' => 'in_scope', 'scope_decided_at' => now()]);
    backJobVisit(makeBackJob($mine, $coordinator, $taken), BackJobScheduleStatus::Proposed);
    backJobVisit(makeBackJob($mine, $coordinator, $taken), BackJobScheduleStatus::Approved);
    backJobVisit(makeBackJob($mine, $coordinator, [...$taken, 'process_status' => 'in_progress']), BackJobScheduleStatus::Approved);
    // Logged in October, completed within the dates.
    makeBackJob($mine, $coordinator, [...$taken, 'process_status' => 'completed', 'completed_at' => Date::parse('2026-11-10 09:00'), 'created_at' => Date::parse('2026-10-20 09:00')]);
    // Another coordinator's.
    makeBackJob($project($other), $other);

    $section = overviewSection($this->actingAs($coordinator)->get(route('insight.index')), 'coordinator');
    $figures = overviewFigures($section);

    expect($figures['logged'])->toMatchArray(['value' => 5, 'previous' => 1])
        ->and($figures['completed'])->toMatchArray(['value' => 1, 'previous' => 0])
        ->and($figures['needsAction'])->toMatchArray(['value' => 2, 'emphasis' => true, 'url' => route('backlog.index', ['status' => 'mine'])])
        ->and($figures['open'])->toMatchArray(['value' => 2, 'url' => route('backlog.index', ['status' => 'open'])])
        ->and($figures['scheduling']['value'])->toBe(2)
        ->and($figures['inProgress']['value'])->toBe(1)
        ->and($figures['projects']['value'])->toBe(1)
        ->and(collect($section['tasks'])->pluck('count', 'key')->all())->toBe(['approve' => 1, 'handOff' => 1])
        // The approved visits in the next week.
        ->and($section['upcoming'])->toHaveCount(2)
        ->and($section['upcoming'][0]['title'])->toStartWith('BJ-');

    // The admin may open it too, worded about them.
    $this->actingAs($this->admin)->get(route('insight.index', ['as' => $coordinator->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections.0.title', "Cora's back jobs")
            ->where('sections.0.figures.2.label', 'Needs their action')
            ->where('viewAs.options', fn ($options): bool => collect($options)->contains(fn (array $option): bool => $option['name'] === 'Cora' && $option['role'] === 'Service Coordinator')));
});

it('lets the admin, and only the admin, view a staff member\'s Insight', function (): void {
    overviewSalesWorld($this);

    $this->actingAs($this->admin)->get(route('insight.index', ['as' => $this->ana->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('viewingAs', $this->ana->id)
            ->where('subject.name', 'Ana')
            ->where('sections.0.kind', 'sales')
            // Worded about Ana, not the admin.
            ->where('sections.0.title', "Ana's sales")
            ->where('sections.0.note', 'The inquiries assigned to them and the walk-ins they own.')
            ->where('sections.0.figures.0.value', 3)
            ->where('sections.0.figures.4.group', 'Their pipeline')
            ->where('viewAs.options', fn ($options): bool => collect($options)->pluck('name')->contains('Ana')));

    $this->actingAs($this->ben)->get(route('insight.index', ['as' => $this->ana->id]))->assertForbidden();
    $this->actingAs($this->admin)->get(route('insight.index', ['as' => $this->client->id]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('insight.index', ['as' => $this->admin->id]))->assertNotFound();
});

it('is not a client\'s page', function (): void {
    $this->actingAs($this->client)->get(route('insight.index'))->assertForbidden();
});
