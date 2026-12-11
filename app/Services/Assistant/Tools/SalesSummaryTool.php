<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Permission;
use App\Models\AssistantConversation;
use App\Models\User;
use App\Repositories\Contracts\SalesReportRepositoryInterface;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;

/**
 * Sales over a span, as the Sales page counts them (SalesReportRepository):
 * contracts won (dated by when sales first marked them won) and their value,
 * cash received, the win rate and value by service, month by month too; and,
 * as of now, open quotes and what is left to collect. Over the inquiries the
 * person may see: everything for the admin and the owner, their own book for
 * sales.
 */
class SalesSummaryTool implements AssistantTool
{
    private const MAX_DAYS = 731;

    public function __construct(private readonly SalesReportRepositoryInterface $reports) {}

    public function name(): string
    {
        return 'sales_summary';
    }

    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => 'Sales figures over a span of dates, counted exactly as Regray\'s Sales page counts them: contracts won (count and contract value, dated by when the project was first marked won), cash received (payments, refunds, net), the win rate, contract value by service, and the same month by month. Also, as of now: open quotes and the total balance left to collect. Covers only the projects the person asking may see. Use it for any question about sales totals, wins, revenue, cash or trends. Spans of up to two years.',
            'inputSchema' => ToolInput::schema([
                'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD, in Manila time.'],
                'to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD, included.'],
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
        return 'Read the sales report for '.self::spanLabel($input);
    }

    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult
    {
        [$from, $to] = ToolInput::span($input, self::MAX_DAYS);
        $won = $this->reports->contractsWon($user, $from, $to);
        $rejected = $this->reports->rejectedCount($user, $from, $to);

        return new ToolResult(
            data: [
                'span' => ['from' => ToolInput::day($from), 'to' => ToolInput::day($to)],
                'currency' => 'PHP',
                'contractsWon' => $won,
                'cash' => $this->reports->cash($user, $from, $to),
                'winRate' => [
                    'won' => $won['count'],
                    'rejected' => $rejected,
                    'percent' => $won['count'] + $rejected === 0 ? null : (int) round($won['count'] * 100 / ($won['count'] + $rejected)),
                ],
                'contractsByService' => $this->reports->contractsByService($user, $from, $to),
                'byMonth' => $this->months($user, $from, $to),
                'asOfNow' => [
                    'openQuotes' => $this->reports->openQuotes($user),
                    'balanceToCollect' => $this->reports->balanceToCollect($user),
                ],
            ],
            sources: [[
                'kind' => 'report',
                'title' => 'Sales report · '.self::spanLabel($input),
                'href' => $user->can(Permission::SalesView->value) ? route('sales.index', absolute: false) : null,
            ]],
        );
    }

    /**
     * Each month the span touches: contracts won and cash, within the span.
     *
     * @return list<array<string, mixed>>
     */
    private function months(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = ScheduleService::timezone();
        $cash = $this->reports->cashByMonth($user, $from->startOfMonth(), $timezone);
        $months = [];

        for ($month = $from->startOfMonth(); $month <= $to; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $start = $month->max($from);
            $end = $month->endOfMonth()->min($to);

            $months[] = [
                'month' => $month->format('F Y'),
                'contractsWon' => $this->reports->contractsWon($user, $start, $end),
                'cash' => $cash[$key] ?? ['payments' => '0.00', 'refunds' => '0.00'],
            ];
        }

        return $months;
    }

    /** @param array<string, mixed> $input */
    private static function spanLabel(array $input): string
    {
        try {
            $from = ToolInput::date($input, 'from');
            $to = ToolInput::date($input, 'to');
        } catch (ToolInputException) {
            return 'the dates asked';
        }

        return $from->format('M j, Y').' – '.$to->format('M j, Y');
    }
}
