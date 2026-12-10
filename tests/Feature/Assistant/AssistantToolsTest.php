<?php

use App\Enums\InquiryStatusTrack;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\AssistantSetting;
use App\Models\Inquiry;
use App\Models\InquiryStatusHistory;
use App\Models\PaymentTransaction;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Assistant\AssistantPromptBuilder;
use App\Services\Assistant\AssistantToolbox;
use App\Services\Assistant\SourceLinks;
use App\Services\Assistant\Tools\CollectionsTool;
use App\Services\Assistant\Tools\FindProjectsTool;
use App\Services\Assistant\Tools\ProjectDetailsTool;
use App\Services\Assistant\Tools\SalesSummaryTool;
use App\Services\Assistant\Tools\ScheduleTool;
use App\Services\Assistant\Tools\ToolInputException;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Date;

/*
 * The AI Assistant's lookups read only what the person asking may already
 * read in Regray: everything for the admin and the owner, their own book for
 * sales. A project outside it is not found, the same as one that does not
 * exist.
 */

function assistantWonAt(Inquiry $inquiry, SalesStatus $to, string $at): void
{
    InquiryStatusHistory::query()->create([
        'inquiry_id' => $inquiry->id,
        'track' => InquiryStatusTrack::Sales,
        'to_status' => $to->value,
        'changed_at' => Date::parse($at, 'Asia/Manila'),
    ]);
}

function assistantPayment(Inquiry $inquiry, string $amount, string $at): void
{
    PaymentTransaction::query()->create([
        'inquiry_id' => $inquiry->id,
        'kind' => 'payment',
        'amount' => $amount,
        'received_at' => Date::parse($at, 'Asia/Manila'),
        'created_at' => now(),
    ]);
}

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    seedInquiryCatalog();
    Date::setTestNow(Date::parse('2026-12-09 10:00', 'Asia/Manila'));

    $this->world = visibilityWorld();
    $this->sales = $this->world['users']['sales'];
    $this->owner = $this->world['users']['owner'];
    $this->admin = $this->world['users']['admin'];
});

it('finds a project for its sales handler, and not for another sales member', function (): void {
    $details = app(ProjectDetailsTool::class);
    $other = User::factory()->role(Role::Sales)->create();

    $mine = $details->run($this->sales, ['reference' => 'INQ-V5']);
    expect($mine->data['found'])->toBeTrue()
        ->and($mine->data['reference'])->toBe('INQ-V5')
        ->and($mine->sources[0]['href'])->toBe('/dashboard/inquiry/INQ-V5');

    // Another rep's project reads exactly like one that does not exist.
    expect($details->run($other, ['reference' => 'INQ-V5'])->data)->toBe(['found' => false, 'message' => 'No project matches INQ-V5.'])
        ->and($details->run($other, ['reference' => 'INQ-NOPE'])->data)->toBe(['found' => false, 'message' => 'No project matches INQ-NOPE.'])
        ->and($details->run($this->sales, ['reference' => 'INQ-V3'])->data['found'])->toBeFalse()
        ->and($details->run($this->owner, ['reference' => 'INQ-V3'])->data['found'])->toBeTrue()
        ->and($details->run($this->admin, ['reference' => 'inq-v3'])->data['found'])->toBeTrue();
});

it('searches only the projects the person may see', function (): void {
    $find = app(FindProjectsTool::class);
    $input = ['query' => 'INQ-V', 'started_from' => null, 'started_to' => null, 'status' => null, 'limit' => 25];

    $references = fn (User $user): array => collect($find->run($user, $input)->data['projects'])->pluck('reference')->sort()->values()->all();

    expect($references($this->sales))->toBe(['INQ-V4', 'INQ-V5'])
        ->and($find->run($this->sales, $input)->data['totalMatching'])->toBe(2)
        ->and($references($this->owner))->toHaveCount(7);
});

it('gives a project\'s dates and money from its history and payments', function (): void {
    $inquiry = $this->world['inquiries']['salesAssigned'];
    $inquiry->forceFill([
        'created_at' => Date::parse('2026-09-18 09:00', 'Asia/Manila'),
        'sales_status' => SalesStatus::Won,
        'payment_status' => PaymentStatus::Partial,
        'contract_total' => '1200000',
    ])->save();
    assistantWonAt($inquiry, SalesStatus::Won, '2026-10-20 15:00');
    assistantPayment($inquiry, '600000', '2026-10-22 10:00');

    $data = app(ProjectDetailsTool::class)->run($this->sales, ['reference' => 'INQ-V5'])->data;

    expect($data['dates']['started'])->toBe('Sep 18, 2026')
        ->and($data['dates']['won'])->toBe('Oct 20, 2026')
        ->and($data['money']['paidNet'])->toBe('600000.00')
        ->and($data['money']['balance'])->toBe('600000.00')
        ->and($data['team']['assigned'][0]['name'])->toBe('Sales');
});

it('counts sales and collections over the person\'s own book only', function (): void {
    $mine = $this->world['inquiries']['salesAssigned'];
    $theirs = $this->world['inquiries']['foreign'];

    foreach ([[$mine, '100000'], [$theirs, '900000']] as [$inquiry, $total]) {
        $inquiry->forceFill(['sales_status' => SalesStatus::Won, 'payment_status' => PaymentStatus::Awaiting, 'contract_total' => $total])->save();
        assistantWonAt($inquiry, SalesStatus::Won, '2026-12-02 10:00');
    }

    $span = ['from' => '2026-12-01', 'to' => '2026-12-31'];
    $sales = app(SalesSummaryTool::class);

    expect($sales->run($this->sales, $span)->data['contractsWon'])->toBe(['count' => 1, 'total' => '100000.00'])
        ->and($sales->run($this->owner, $span)->data['contractsWon'])->toBe(['count' => 2, 'total' => '1000000.00'])
        ->and(app(CollectionsTool::class)->run($this->sales, ['limit' => 10])->data['balanceToCollect'])->toBe(['count' => 1, 'total' => '100000.00'])
        ->and(app(CollectionsTool::class)->run($this->owner, ['limit' => 10])->data['balanceToCollect']['total'])->toBe('1000000.00');
});

it('lists the person\'s appointments in a span', function (): void {
    Schedule::query()->forceCreate([
        'inquiry_id' => $this->world['inquiries']['salesAssigned']->id,
        'title' => 'Measure the kitchen',
        'arrival_at' => Date::parse('2026-12-10 14:00', 'Asia/Manila'),
        'status' => 'confirmed',
        'booked_by_type' => 'staff',
    ]);
    Schedule::query()->forceCreate([
        'inquiry_id' => $this->world['inquiries']['foreign']->id,
        'title' => 'Someone else\'s visit',
        'arrival_at' => Date::parse('2026-12-10 16:00', 'Asia/Manila'),
        'status' => 'confirmed',
        'booked_by_type' => 'staff',
    ]);

    $input = ['from' => '2026-12-07', 'to' => '2026-12-13', 'include_cancelled' => false];
    $schedule = app(ScheduleTool::class);

    expect(collect($schedule->run($this->sales, $input)->data['appointments'])->pluck('title')->all())->toBe(['Measure the kitchen'])
        ->and($schedule->run($this->sales, $input)->data['appointments'][0]['when'])->toBe('Thu, Dec 10, 2026, 2:00 PM')
        ->and($schedule->run($this->owner, $input)->data['count'])->toBe(2);
});

it('checks the model\'s input before a query uses it', function (array $input, string $message): void {
    expect(fn () => app(SalesSummaryTool::class)->run($this->admin, $input))
        ->toThrow(ToolInputException::class, $message);
})->with([
    'not a date' => [['from' => 'last month', 'to' => '2026-12-01'], '`from` must be a date like 2026-12-01.'],
    'not a real date' => [['from' => '2026-02-30', 'to' => '2026-03-01'], '`from` is not a real date: 2026-02-30.'],
    'backwards' => [['from' => '2026-12-01', 'to' => '2026-11-01'], '`to` must not be before `from`.'],
    'too long' => [['from' => '2020-01-01', 'to' => '2026-12-01'], 'Ask for at most 731 days at a time.'],
]);

it('offers only the lookups AI Settings leaves on and the person may make', function (): void {
    $settings = AssistantSetting::current();
    $toolbox = app(AssistantToolbox::class);

    expect(array_keys($toolbox->for($this->sales, $settings)))
        ->toBe(['sales_summary', 'collections', 'find_projects', 'project_details', 'schedule', 'backlog', 'create_quotation_letter', 'get_quotation_letter', 'save_quotation_letter']);

    $settings->update(['read_projects' => false, 'read_schedules' => false, 'allow_quotation_letters' => false]);

    expect(array_keys($toolbox->for($this->sales, $settings->refresh())))->toBe(['sales_summary', 'collections', 'backlog']);
});

it('tells the model whose figures they are, and today\'s date', function (): void {
    $settings = AssistantSetting::current();
    $prompts = app(AssistantPromptBuilder::class);
    $now = CarbonImmutable::now();

    $forSales = $prompts->system($this->sales, $settings, app(AssistantToolbox::class)->for($this->sales, $settings), $now);
    $forOwner = $prompts->system($this->owner, $settings, app(AssistantToolbox::class)->for($this->owner, $settings), $now);

    expect($forSales[0])->toBe($forOwner[0])
        ->and($forSales[0]['cacheControl'])->toBe(['type' => 'ephemeral'])
        ->and($forSales[0]['text'])->toContain('Look things up again even when an earlier message')
        ->and($forSales[0]['text'])->toContain("- Legal or tax advice\n- Personal or HR matters about staff\n- Predicting when a client will pay")
        ->and($forSales[1]['text'])->toContain('Wednesday, December 9, 2026')
        ->and($forSales[1]['text'])->toContain('only their own projects')
        ->and($forOwner[1]['text'])->toContain('every project in Regray');
});

it('links a source only to a page the reader may open now', function (): void {
    $sources = [
        ['kind' => 'report', 'title' => 'Sales report'],
        ['kind' => 'project', 'title' => 'INQ-V5 · Project', 'reference' => 'INQ-V5'],
        ['kind' => 'project', 'title' => 'INQ-V3 · Project', 'reference' => 'INQ-V3'],
        ['kind' => 'backlog', 'title' => 'Backlog'],
    ];
    $links = app(SourceLinks::class);

    expect(array_column($links->resolve($this->sales, $sources), 'href'))
        ->toBe([null, '/dashboard/inquiry/INQ-V5', null, '/dashboard/backlog'])
        ->and(array_column($links->resolve($this->owner, $sources), 'href'))
        ->toBe(['/dashboard/sales', '/dashboard/inquiry/INQ-V5', '/dashboard/inquiry/INQ-V3', '/dashboard/backlog']);
});

/**
 * Its nullable (type array) and anyOf fields, and the fields not listed as
 * required, counted through nested objects and arrays.
 *
 * @return array{unions: int, optional: int}
 */
function strictSchemaCounts(array $schema): array
{
    $unions = 0;
    $optional = 0;

    foreach ($schema['properties'] ?? [] as $name => $property) {
        $unions += (is_array($property['type'] ?? null) || isset($property['anyOf'])) ? 1 : 0;
        $optional += in_array($name, $schema['required'] ?? [], true) ? 0 : 1;

        foreach ([$property, $property['items'] ?? []] as $nested) {
            if (($nested['type'] ?? null) === 'object') {
                $inner = strictSchemaCounts($nested);
                $unions += $inner['unions'];
                $optional += $inner['optional'];
            }
        }
    }

    return ['unions' => $unions, 'optional' => $optional];
}

it('keeps its strict lookups within what the API compiles in one request', function (): void {
    // At most 20 strict tools, 16 nullable or anyOf fields and 24 optional fields across all their schemas.
    foreach ([$this->admin, $this->sales, $this->owner] as $user) {
        $strict = array_values(array_filter(
            app(AssistantToolbox::class)->for($user, AssistantSetting::current()),
            fn ($tool): bool => $tool->definition()['strict'],
        ));
        $counts = array_map(fn ($tool): array => strictSchemaCounts($tool->definition()['inputSchema']), $strict);

        expect(count($strict))->toBeLessThanOrEqual(20)
            ->and(array_sum(array_column($counts, 'unions')))->toBeLessThanOrEqual(16)
            ->and(array_sum(array_column($counts, 'optional')))->toBeLessThanOrEqual(24);
    }
});
