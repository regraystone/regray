<?php

namespace App\Services\Assistant\Tools;

use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Models\AssistantConversation;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\User;
use App\Repositories\Contracts\SalesReportRepositoryInterface;
use App\Services\SalesReportService;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;

/**
 * What is left to collect, as of now, as the Sales page counts it: won
 * projects' contract totals less what has been paid and not refunded; the
 * projects that owe the most; and how many projects sit at each payment
 * status. Over the inquiries the person may see.
 */
class CollectionsTool implements AssistantTool
{
    public function __construct(private readonly SalesReportRepositoryInterface $reports) {}

    public function name(): string
    {
        return 'collections';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'What is left to collect right now, counted exactly as Regray\'s Sales page counts it: the total balance still owed on won projects, the projects with the largest balances (contract total, paid so far net of refunds, balance, payment status, last payment), and how many projects are at each payment status. Covers only the projects the person asking may see.',
            'inputSchema' => ToolInput::schema([
                'limit' => ['type' => 'integer', 'description' => 'How many of the largest balances to list, 1 to 25.'],
            ]),
            'strict' => true,
            'eagerInputStreaming' => true,
        ];
    }

    public function availableTo(User $user): bool
    {
        return true;
    }

    public function label(array $input): string
    {
        return 'Read balances to collect';
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        $limit = ToolInput::limit($input, 10, 25);
        $counts = $this->reports->byPaymentStatus($user);

        return new ToolResult(
            data: [
                'asOf' => ToolInput::day(CarbonImmutable::now()),
                'currency' => 'PHP',
                'balanceToCollect' => $this->reports->balanceToCollect($user),
                'largestBalances' => $this->reports->largestBalances($user, $limit)
                    ->map(fn (Inquiry|BackJob $owing): array => [
                        'reference' => $owing->reference,
                        'project' => $owing instanceof BackJob ? "Back job: {$owing->title} (inquiry {$owing->inquiry->reference})" : $owing->name,
                        'client' => SalesReportService::inquiryOf($owing)->clientRecord->full_name ?? SalesReportService::inquiryOf($owing)->client->name ?? null,
                        'service' => SalesReportService::serviceOf($owing),
                        'contractTotal' => (string) $owing->contract_total,
                        'paid' => (string) $owing->getAttribute('paid_net'),
                        'balance' => (string) $owing->getAttribute('balance'),
                        'paymentStatus' => $owing->payment_status?->label(),
                        'lastPayment' => ($last = $owing->getAttribute('last_payment_at')) === null
                            ? null
                            : ToolInput::day(CarbonImmutable::parse((string) $last)->setTimezone(ScheduleService::timezone())),
                    ])
                    ->values()
                    ->all(),
                'byPaymentStatus' => array_map(fn (PaymentStatus $status): array => [
                    'status' => $status->label(),
                    ...($counts[$status->value] ?? ['count' => 0, 'total' => '0.00']),
                ], PaymentStatus::cases()),
            ],
            sources: [[
                'kind' => 'payments',
                'title' => 'Payments · as of '.CarbonImmutable::now(ScheduleService::timezone())->format('M j, Y'),
                'href' => $user->can(Permission::SalesView->value) ? route('sales.index', absolute: false) : null,
            ]],
        );
    }
}
