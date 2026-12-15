<?php

namespace App\Services;

use App\Data\StaffVisibility;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\SalesPeriod;
use App\Models\BackJob;
use App\Models\BackJobPayment;
use App\Models\Inquiry;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Repositories\Contracts\SalesReportRepositoryInterface;
use Carbon\CarbonImmutable;

/**
 * The Sales page: the money side of the inquiries the reader may see. The
 * admin and the owner see every inquiry; accounting every one at its stage,
 * the whole team's book (Inquiry::visibleTo()).
 *
 * Read only, from what the inquiries already hold: the contract total sales
 * sets when it wins one, the quoted total, the payments and refunds
 * accounting records, and the payment status accounting sets. Their
 * out-of-scope back jobs count the same way, each as a sale of its own
 * (SalesReportRepository): under "Back jobs" by service.
 *
 * - Contracts won, cash, refunds, the win rate and contract value by service
 *   cover the chosen span (SalesPeriod); a contract is dated by when sales
 *   first marked the inquiry won, cash by when it was received.
 * - What is still to collect and the open quotes are as of now.
 * - Cash by month is always the last 12 months, this one included.
 *
 * Months and spans run on the studio's clock (config('schedule.timezone')).
 */
class SalesReportService
{
    public const BALANCES_SHOWN = 10;

    public const TRANSACTIONS_SHOWN = 8;

    public const MONTHS_SHOWN = 12;

    public function __construct(
        private readonly SalesReportRepositoryInterface $reports,
    ) {}

    /** @return array<string, mixed> */
    public function report(User $user, SalesPeriod $period, CarbonImmutable $now): array
    {
        $timezone = ScheduleService::timezone();
        $now = $now->setTimezone($timezone);
        $from = $period->startsAt($now);

        $won = $this->reports->contractsWon($user, $from, $now);
        $rejected = $this->reports->rejectedCount($user, $from, $now);
        $visibility = StaffVisibility::for($user);

        return [
            'period' => $period->value,
            'periods' => array_map(
                fn (SalesPeriod $option): array => ['value' => $option->value, 'label' => $option->label()],
                SalesPeriod::cases(),
            ),
            'scope' => match (true) {
                $visibility->everything => 'all',
                $visibility->accountingStage => 'team',
                default => 'assigned',
            },
            'figures' => [
                'contractsWon' => $won,
                'cash' => $this->reports->cash($user, $from, $now),
                'balance' => $this->reports->balanceToCollect($user),
                'openQuotes' => $this->reports->openQuotes($user),
                'winRate' => [
                    'won' => $won['count'],
                    'rejected' => $rejected,
                    'rate' => $won['count'] + $rejected === 0 ? null : (int) round($won['count'] * 100 / ($won['count'] + $rejected)),
                ],
            ],
            'months' => $this->months($user, $now, $timezone),
            'byService' => $this->reports->contractsByService($user, $from, $now),
            'byPaymentStatus' => $this->paymentStatuses($user),
            'balances' => $this->reports->largestBalances($user, self::BALANCES_SHOWN)
                ->map(fn (Inquiry|BackJob $owing): array => [
                    'reference' => $owing->reference,
                    'client' => self::clientName(self::inquiryOf($owing)),
                    'service' => self::serviceOf($owing),
                    'contractTotal' => (string) $owing->contract_total,
                    'paid' => (string) $owing->getAttribute('paid_net'),
                    'balance' => (string) $owing->getAttribute('balance'),
                    'paymentStatus' => $owing->payment_status?->label(),
                    'lastPaymentAt' => self::isoOrNull($owing->getAttribute('last_payment_at')),
                    'url' => self::urlOf($user, $owing),
                ])
                ->values()
                ->all(),
            'transactions' => $this->reports->recentTransactions($user, self::TRANSACTIONS_SHOWN)
                ->map(fn (PaymentTransaction|BackJobPayment $transaction): array => [
                    // Unique across both tables, for the page's list keys.
                    'id' => $transaction instanceof BackJobPayment ? "back-job-{$transaction->id}" : (string) $transaction->id,
                    'kind' => $transaction instanceof BackJobPayment ? 'payment' : $transaction->kind,
                    'backJob' => $transaction instanceof BackJobPayment,
                    'amount' => (string) $transaction->amount,
                    'receivedAt' => $transaction->received_at->toIso8601String(),
                    'reference' => self::paidToward($transaction)->reference,
                    'client' => self::clientName(self::inquiryOf(self::paidToward($transaction))),
                    'recordedBy' => $transaction->recordedBy?->name,
                    'url' => self::urlOf($user, self::paidToward($transaction)),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * The last 12 months, oldest first, each with its payments and refunds,
     * a month with none at "0.00".
     *
     * @return list<array{month: string, payments: string, refunds: string}>
     */
    private function months(User $user, CarbonImmutable $now, string $timezone): array
    {
        $first = $now->startOfMonth()->subMonths(self::MONTHS_SHOWN - 1);
        $cash = $this->reports->cashByMonth($user, $first, $timezone);
        $months = [];

        for ($month = $first; $month <= $now; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $months[] = ['month' => $key, ...($cash[$key] ?? ['payments' => '0.00', 'refunds' => '0.00'])];
        }

        return $months;
    }

    /**
     * Every payment status in its order, each with how many inquiries have it
     * and their contract value, none at 0.
     *
     * @return list<array{status: string, label: string, count: int, total: string}>
     */
    private function paymentStatuses(User $user): array
    {
        $counts = $this->reports->byPaymentStatus($user);

        return array_map(fn (PaymentStatus $status): array => [
            'status' => $status->value,
            'label' => $status->label(),
            ...($counts[$status->value] ?? ['count' => 0, 'total' => '0.00']),
        ], PaymentStatus::cases());
    }

    public static function clientName(Inquiry $inquiry): string
    {
        return $inquiry->clientRecord->full_name ?? $inquiry->client->name ?? '—';
    }

    /** The inquiry itself, or a back job's inquiry: whose client it is. */
    public static function inquiryOf(Inquiry|BackJob $owing): Inquiry
    {
        return $owing instanceof BackJob ? $owing->inquiry : $owing;
    }

    /** What a payment was toward: its inquiry, or its back job. */
    public static function paidToward(PaymentTransaction|BackJobPayment $payment): Inquiry|BackJob
    {
        return $payment instanceof BackJobPayment ? $payment->backJob : $payment->inquiry;
    }

    /** The inquiry's service, or "Back job · New shelf". */
    public static function serviceOf(Inquiry|BackJob $owing): string
    {
        return $owing instanceof BackJob ? "Back job · {$owing->title}" : ($owing->serviceLabel() ?? '—');
    }

    /** The inquiry's page, or the back job's for one who opens the Backlog (its inquiry's otherwise). */
    public static function urlOf(User $user, Inquiry|BackJob $owing): string
    {
        if ($owing instanceof Inquiry) {
            return route('inquiry.show', $owing->reference);
        }

        return $user->can(Permission::BacklogView->value)
            ? route('backlog.show', $owing->reference)
            : route('inquiry.show', $owing->inquiry->reference);
    }

    private static function isoOrNull(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value)->toIso8601String();
    }
}
