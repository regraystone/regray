<?php

namespace App\Services;

use App\Data\OverviewRange;
use App\Enums\BackJobStatus;
use App\Enums\BackJobStatusGroup;
use App\Enums\DueStatus;
use App\Enums\InquiryStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\BackJobPayment;
use App\Models\BackJobSchedule;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\PaymentTransaction;
use App\Models\QuotationApproval;
use App\Models\Schedule;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Repositories\Contracts\ConversationRepositoryInterface;
use App\Repositories\Contracts\OverviewInsightsRepositoryInterface;
use App\Repositories\Contracts\OverviewRepositoryInterface;
use App\Repositories\Contracts\SalesReportRepositoryInterface;
use App\Repositories\Eloquent\EloquentInquiryRepository;
use App\Repositories\Eloquent\OverviewRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection as BaseCollection;

/**
 * The Insight page (it was called Overview, and keeps that name inside the
 * code and in its `overview.view` permission): a different summary for each
 * staff role, of that role's own work only, over the dates chosen
 * (OverviewRange).
 *
 * - Sales: what they closed and lost, closing rate, and their open deals by
 *   status (in negotiation, quoted, on hold).
 * - Marketing: their leads, won and lost decisions, closing rate, what sales
 *   then sold, and what waits on them.
 * - Accounting: what is collected, owed and refunded, by payment status.
 * - Logistics (and the inspector, read-only): jobs by step and against their
 *   deadlines.
 * - Service coordinator: their back jobs, and what waits on them.
 * - Technical: the inquiries they are on and the group chats waiting for them.
 * - Owner: the studio's totals and each marketing and sales person's.
 * - Admin: the accounts and the catalogue, then all the owner sees, and may
 *   view the Insight of any one staff member.
 *
 * Someone with two roles sees both. Every figure is read through the same
 * visibility rules as the lists it links to.
 *
 * Each section is `{kind, title, figures, tasks, ...}`. A figure is
 * `{key, label, value, format, previous, note, dated, group, url, emphasis}`:
 * a dated figure is within the dates, with `previous` the same figure over as
 * many days just before; the rest are as of now (`previous` null), under
 * "Right now" or, with a `group`, "Right now · {group}".
 */
class OverviewService
{
    /** How many rows a to-do or list shows. */
    public const ROWS = 5;

    /** How many days "coming up" looks ahead. */
    public const AHEAD_DAYS = 7;

    public function __construct(
        private readonly OverviewRepositoryInterface $overview,
        private readonly SalesReportRepositoryInterface $reports,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly OverviewInsightsRepositoryInterface $insights,
        private readonly BackJobRepositoryInterface $backJobs,
    ) {}

    /**
     * @return array{range: array<string, mixed>, showsDates: bool, subject: array{id: int, name: string, roles: list<string>}, viewAs: array{options: list<array{id: int, name: string, role: string}>}|null, sections: list<array<string, mixed>>}
     */
    public function overview(User $viewer, User $subject, OverviewRange $range, CarbonImmutable $now): array
    {
        $roles = self::roles($subject);
        $sections = [];

        // The admin's own figures on top, then everything the owner sees.
        if (in_array(Role::Admin, $roles, true)) {
            $sections[] = $this->admin($range, $now);
        }

        if (in_array(Role::Admin, $roles, true) || in_array(Role::Owner, $roles, true)) {
            $sections[] = $this->team($subject, $range, $now);
        }

        foreach ($roles as $role) {
            $section = match ($role) {
                Role::Sales => $this->sales($subject, $range, $now),
                Role::Marketing => $this->marketing($subject, $range, $now),
                Role::Accounting => $this->accounting($subject, $range, $now),
                Role::Logistics => $this->logistics($subject, $range, $now),
                Role::Inspector => $this->logistics($subject, $range, $now),
                Role::ServiceCoordinator => $this->coordinator($subject, $range, $now),
                Role::Technical => $this->technical($subject, $now),
                default => null,
            };

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        if (! $subject->is($viewer)) {
            $sections = array_map(fn (array $section): array => self::aboutThem($section, $subject->name), $sections);
        }

        return [
            'range' => $range->toArray(),
            // Technical's overview is as of now, with nothing dated to filter.
            'showsDates' => collect($sections)->contains(fn (array $section): bool => $section['kind'] !== 'technical'),
            'subject' => [
                'id' => $subject->id,
                'name' => $subject->name,
                'roles' => array_values(array_filter(array_map(fn (Role $role): ?string => $role->label() ?? ($role === Role::Admin ? 'Admin' : null), $roles))),
            ],
            'viewAs' => $viewer->hasRole(Role::superAdmin()->value) ? ['options' => $this->viewAsOptions()] : null,
            'sections' => $sections,
        ];
    }

    /**
     * A section as the admin reads it of someone else: "Ana's sales", "assigned
     * to them", rather than "you".
     *
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private static function aboutThem(array $section, string $name): array
    {
        $them = fn (?string $text): ?string => $text === null ? null : strtr($text, [
            'assigned to you' => 'assigned to them',
            'you are assigned' => 'they are assigned',
            'you own' => 'they own',
            'you hold' => 'they hold',
            'you opened' => 'they opened',
            'you coordinate' => 'they coordinate',
            'your decision' => 'their decision',
            'your action' => 'their action',
            'Your pipeline' => 'Their pipeline',
            'waiting for you' => 'waiting for them',
            'waiting on you' => 'waiting on them',
            'with you' => 'with them',
            'you have not read' => 'they have not read',
            'Of the leads you won' => 'Of the leads they won',
        ]);

        /** @var list<array<string, mixed>> $figures */
        $figures = $section['figures'];
        /** @var list<array<string, mixed>> $tasks */
        $tasks = $section['tasks'];

        return [
            ...$section,
            'title' => preg_replace('/^Your /', $name."'s ", (string) $section['title']),
            'note' => $them((string) $section['note']),
            'figures' => array_map(fn (array $figure): array => [...$figure, 'label' => $them((string) $figure['label']), 'note' => $them($figure['note'] ?? null), 'group' => $them($figure['group'] ?? null)], $figures),
            'tasks' => array_map(fn (array $task): array => [...$task, 'label' => $them((string) $task['label'])], $tasks),
        ];
    }

    /** Whether the admin may open this person's overview: any staff member but the admin. */
    public function canViewAs(User $user): bool
    {
        $roles = self::roles($user);

        return $roles !== [] && ! in_array(Role::Admin, $roles, true);
    }

    // --- Sales -------------------------------------------------------------

    /** @return array<string, mixed> */
    private function sales(User $rep, OverviewRange $range, CarbonImmutable $now): array
    {
        $current = $this->overview->salesResults($rep, $range);
        $previous = $this->overview->salesResults($rep, $range->previous());
        $pipeline = $this->overview->salesPipeline($rep);
        $open = self::atStatuses($pipeline, ...OverviewRepository::UNDECIDED);
        $quoted = self::atStatuses($pipeline, SalesStatus::Quoted, SalesStatus::Revision);
        $revisions = $pipeline[SalesStatus::Revision->value]['count'] ?? 0;
        $card = fn (string $key, string $label, array $at, SalesStatus $status, ?string $more = null): array => self::now(
            $key, $label, $at['count'], 'count',
            implode(' · ', array_filter([self::quotedNote($at['total']), $more])) ?: null,
            route('inquiry.index', ['status' => $status->value]),
            'Your pipeline',
        );

        [$toConfirm, $confirmRows] = $this->overview->visitsAwaitingConfirmation($rep, self::ROWS);
        [$toMark, $markRows] = $this->overview->visitsToMarkAttended($rep, $now, self::ROWS);
        [$stale, $staleRows] = $this->overview->staleQuotes($rep, $now, self::ROWS);

        return [
            'kind' => 'sales',
            'title' => 'Your sales',
            'note' => 'The inquiries assigned to you and the walk-ins you own.',
            'figures' => [
                self::figure('won', 'Closed (won)', $current['won'], 'count', $previous['won']),
                self::figure('value', 'Value closed', $current['value'], 'money', $previous['value'], self::unbilled($current['unbilled'])),
                self::figure('lost', 'Lost', $current['lost'], 'count', $previous['lost']),
                self::figure('closing', 'Closing rate', self::rate($current['won'], $current['lost']), 'percent', self::rate($previous['won'], $previous['lost'])),
                $card('negotiation', 'In negotiation', self::atStatuses($pipeline, SalesStatus::Negotiation), SalesStatus::Negotiation),
                $card('quoted', 'Quoted', $quoted, SalesStatus::Quoted, $revisions > 0 ? "{$revisions} in revision" : null),
                $card('onHold', 'On hold', self::atStatuses($pipeline, SalesStatus::OnHold), SalesStatus::OnHold),
                self::now('openPipeline', 'Open pipeline', $open['total'], 'money', $open['count'].($open['count'] === 1 ? ' open inquiry' : ' open inquiries'), group: 'Your pipeline', emphasis: true),
            ],
            'trend' => $this->salesTrend($rep, $range),
            'tasks' => self::tasks([
                self::task('confirm', 'Visits to confirm', $toConfirm, $confirmRows->map(self::visitRow(...)), route('schedule.index')),
                self::task('attended', 'Visits to mark as attended', $toMark, $markRows->map(self::visitRow(...)), route('schedule.index')),
                self::task('staleQuotes', 'Quotes unanswered for '.OverviewRepository::STALE_DAYS.'+ days', $stale, $staleRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Quoted', $inquiry->sales_status_changed_at)), route('inquiry.index')),
                self::countTask('backJobs', 'Back jobs waiting on you (scope or quote)', $this->backJobs->countWaitingOn($rep) ?? 0, route('backlog.index', ['status' => 'mine'])),
            ]),
            'upcoming' => $this->overview->upcomingVisits($rep, $now, self::AHEAD_DAYS, self::ROWS)->map(self::visitRow(...))->values()->all(),
            'insights' => [
                $this->funnel('rep', $rep, $range, withMarketing: false),
                $this->speed($range, [
                    ['quote', 'Days to first quote', fn (OverviewRange $span): ?float => $this->insights->daysToFirstQuote('rep', $rep, $span)],
                    // Already read with the results: $range itself, or the days before it.
                    ['close', 'Days to close', fn (OverviewRange $span): ?float => ($span === $range ? $current : $previous)['averageDaysToClose']],
                ]),
                $this->quotes($rep, $range),
                $this->visits($rep, $range, $now),
                $this->byService($rep, $range),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function salesTrend(?User $rep, OverviewRange $range): array
    {
        $rows = $this->overview->salesTrend($rep, $range);

        return [
            'bucket' => $range->bucket(),
            'series' => [
                ['key' => 'won', 'label' => 'Won'],
                ['key' => 'lost', 'label' => 'Lost'],
            ],
            'points' => array_map(fn (string $start): array => [
                'start' => $start,
                'won' => $rows[$start][SalesStatus::Won->value]['count'] ?? 0,
                'lost' => $rows[$start][SalesStatus::Rejected->value]['count'] ?? 0,
                'value' => $rows[$start][SalesStatus::Won->value]['total'] ?? '0.00',
            ], $range->buckets()),
        ];
    }

    // --- Marketing ---------------------------------------------------------

    /** @return array<string, mixed> */
    private function marketing(User $marketer, OverviewRange $range, CarbonImmutable $now): array
    {
        $current = $this->overview->marketingResults($marketer, $range);
        $previous = $this->overview->marketingResults($marketer, $range->previous());
        $trend = $this->overview->marketingTrend($marketer, $range);

        [$idle, $idleRows] = $this->overview->idleInquiries($marketer, self::ROWS);
        [$bookings, $declined, $bookingRows] = $this->overview->bookingsToAssign($marketer, self::ROWS);
        $support = $this->overview->unclaimedSupportChats();

        return [
            'kind' => 'marketing',
            'title' => 'Your leads',
            'note' => 'The leads you hold and their inquiries.',
            'figures' => [
                self::figure('newLeads', 'New leads', $current['newLeads'], 'count', $previous['newLeads']),
                self::figure('received', 'Inquiries received', $current['received'], 'count', $previous['received']),
                self::figure('won', 'Won · passed to sales', $current['won'], 'count', $previous['won']),
                self::figure('lost', 'Lost', $current['lost'], 'count', $previous['lost']),
                self::figure('closing', 'Closing rate', self::rate($current['won'], $current['lost']), 'percent', self::rate($previous['won'], $previous['lost'])),
                self::figure('sold', 'Sold by sales', $current['sold'], 'count', $previous['sold'], 'Of the leads you won, those sales went on to win: '.self::peso($current['soldValue']).'.'),
                self::now('idle', 'Waiting for your decision', $idle, 'count', 'Inquiries not yet won or lost.', route('leads.index', ['status' => 'idle'])),
                self::now('assign', 'Bookings to assign', $bookings, 'count', $declined > 0 ? "{$declined} declined by sales." : null, route('schedule.index')),
                self::now('support', 'Unclaimed support chats', $support, 'count', null, route('inbox.index')),
            ],
            'trend' => [
                'bucket' => $range->bucket(),
                'series' => [
                    ['key' => 'newLeads', 'label' => 'New leads'],
                    ['key' => 'won', 'label' => 'Won'],
                    ['key' => 'lost', 'label' => 'Lost'],
                ],
                'points' => array_map(fn (string $start): array => [
                    'start' => $start,
                    'newLeads' => $trend[$start]['newLeads'] ?? 0,
                    'won' => $trend[$start]['won'] ?? 0,
                    'lost' => $trend[$start]['lost'] ?? 0,
                ], $range->buckets()),
            ],
            'tasks' => self::tasks([
                self::task('idle', 'Inquiries waiting for your decision', $idle, $idleRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Received', $inquiry->created_at)), route('leads.index', ['status' => 'idle'])),
                self::task('assign', $declined > 0 ? "Bookings to assign ({$declined} declined by sales)" : 'Bookings to assign', $bookings, $bookingRows->map(self::visitRow(...)), route('schedule.index')),
                self::countTask('support', 'Support chats nobody has claimed', $support, route('inbox.index')),
            ]),
            'upcoming' => $this->overview->upcomingVisits($marketer, $now, self::AHEAD_DAYS, self::ROWS)->map(self::visitRow(...))->values()->all(),
            'insights' => [
                $this->funnel('marketer', $marketer, $range, withMarketing: true),
                $this->speed($range, [
                    // Already read with the results: $range itself, or the days before it.
                    ['decide', 'Time to decide', fn (OverviewRange $span): ?float => ($span === $range ? $current : $previous)['averageHoursToDecide'], 'hours'],
                ]),
                $this->sources($marketer, $range),
                $this->visits($marketer, $range, $now),
                $this->popular($marketer, $range),
            ],
        ];
    }

    // --- Accounting --------------------------------------------------------

    /** @return array<string, mixed> */
    private function accounting(User $user, OverviewRange $range, CarbonImmutable $now): array
    {
        $cash = $this->reports->cash($user, $range->from, $range->to);
        $before = $this->reports->cash($user, $range->previous()->from, $range->previous()->to);
        $byStatus = $this->reports->byPaymentStatus($user);

        [$awaiting, $awaitingRows] = $this->overview->awaitingPayment($user, self::ROWS);
        [$refunds, $refundRows] = $this->overview->forRefund($user, self::ROWS);
        $backJobs = $this->backJobs->countWaitingOn($user);
        $status = fn (PaymentStatus $status): array => $byStatus[$status->value] ?? ['count' => 0, 'total' => '0.00'];

        return [
            'kind' => 'accounting',
            'title' => 'Payments',
            'note' => "Your team's inquiries, from won to paid.",
            'figures' => array_filter([
                self::figure('collected', 'Collected', $cash['payments'], 'money', $before['payments']),
                self::figure('refunded', 'Refunded', $cash['refunds'], 'money', $before['refunds']),
                self::figure('fullyPaid', 'Fully paid', $this->overview->fullyPaid($user, $range), 'count', $this->overview->fullyPaid($user, $range->previous()), 'Inquiries paid in full.'),
                self::now('toCollect', 'To collect', $this->reports->balanceToCollect($user)['total'], 'money', 'Balances on won contracts.', emphasis: true),
                self::now('awaiting', 'Awaiting payment', $status(PaymentStatus::Awaiting)['count'], 'count', self::moneyNote($status(PaymentStatus::Awaiting)['total'], 'billed'), route('inquiry.index', ['status' => PaymentStatus::Awaiting->value])),
                self::now('partial', 'Partially paid', $status(PaymentStatus::Partial)['count'], 'count', self::moneyNote($status(PaymentStatus::Partial)['total'], 'in contracts'), route('inquiry.index', ['status' => PaymentStatus::Partial->value])),
                self::now('forRefund', 'For refund', $refunds, 'count', 'Asked by sales.', route('inquiry.index', ['status' => InquiryStatus::ForRefund->value])),
                $backJobs === null ? null : self::now('backJobs', 'Back jobs to be paid', $backJobs, 'count', 'Out of scope, awaiting payment.', route('backlog.index', ['status' => 'mine'])),
            ]),
            'paymentStatuses' => array_map(fn (PaymentStatus $status): array => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => $byStatus[$status->value]['count'] ?? 0,
                'total' => $byStatus[$status->value]['total'] ?? '0.00',
                'url' => route('inquiry.index', ['status' => $status->value]),
            ], PaymentStatus::cases()),
            'tasks' => self::tasks([
                self::task('awaiting', 'Won and awaiting payment', $awaiting, $awaitingRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Awaiting since', $inquiry->payment_status_changed_at)), route('inquiry.index', ['status' => PaymentStatus::Awaiting->value])),
                self::task('refunds', 'Refund requests from sales', $refunds, $refundRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Asked', $inquiry->sales_status_changed_at)), route('inquiry.index')),
                self::countTask('backJobs', 'Back jobs awaiting payment', $backJobs ?? 0, route('backlog.index', ['status' => 'mine'])),
            ]),
            'transactions' => $this->reports->recentTransactions($user, self::ROWS)
                ->map(fn (PaymentTransaction|BackJobPayment $transaction): array => [
                    'title' => ($transaction instanceof PaymentTransaction && $transaction->kind === 'refund' ? 'Refund · ' : 'Payment · ').SalesReportService::paidToward($transaction)->reference,
                    'detail' => SalesReportService::clientName(SalesReportService::inquiryOf(SalesReportService::paidToward($transaction))),
                    'amount' => (string) $transaction->amount,
                    'kind' => $transaction instanceof BackJobPayment ? 'payment' : $transaction->kind,
                    'at' => $transaction->received_at->toIso8601String(),
                    'url' => SalesReportService::urlOf($user, SalesReportService::paidToward($transaction)),
                ])
                ->values()
                ->all(),
            'insights' => [
                $this->ageing($user, $now),
                $this->speed($range, [
                    ['paid', 'Days from won to fully paid', fn (OverviewRange $span): ?float => $this->insights->daysWonToPaid($user, $span)],
                ]),
            ],
        ];
    }

    // --- Logistics ---------------------------------------------------------

    /**
     * Logistics' jobs, from the job order to completion: every job, for the
     * logistics team (which reads every inquiry whose logistics has started)
     * and the inspector (who reads every inquiry) alike. No money: that is
     * the owner's.
     *
     * @return array<string, mixed>
     */
    private function logistics(User $user, OverviewRange $range, CarbonImmutable $now): array
    {
        $timezone = $range->timezone;
        $steps = $this->overview->processCounts($user);
        $due = $this->overview->dueCounts($user, $now, $timezone);

        [$newOrders, $newRows] = $this->overview->jobsAt($user, [ProcessStatus::OrderReceived], self::ROWS);
        [$overdue, $overdueRows] = $this->overview->overdueJobs($user, $now, $timezone, self::ROWS);
        [$stuck, $stuckRows] = $this->overview->jobsAt($user, [ProcessStatus::OnHold, ProcessStatus::Delayed], self::ROWS);
        // Null for the inspector, whom no back job waits on.
        $backJobs = $this->backJobs->countWaitingOn($user);
        $onTime = $this->onTime($user, $range);

        return [
            'kind' => 'logistics',
            'title' => 'Jobs',
            'note' => 'Every job, from the job order to completion.',
            'figures' => array_filter([
                self::figure('completed', 'Completed', $this->overview->completedJobs($user, $range), 'count', $this->overview->completedJobs($user, $range->previous())),
                // The On time insight's own rate, as a card.
                [...$onTime['figures'][0], 'key' => 'onTime', 'label' => 'Finished on time'],
                self::now('active', 'Active jobs', array_sum($steps), 'count', 'From the job order to installation.'),
                self::now('dueSoon', 'Due within '.DueStatus::DUE_SOON_DAYS.' days', $due['dueSoon'], 'count'),
                self::now('overdue', 'Overdue', $due['overdue'], 'count', 'Past their deadline.'),
                self::now('stuck', 'On hold or delayed', $stuck, 'count'),
                $backJobs === null ? null : self::now('backJobs', 'Back jobs with you', $backJobs, 'count', 'To schedule or work.', route('backlog.index', ['status' => 'mine'])),
            ]),
            'steps' => array_map(fn (ProcessStatus $status): array => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => $steps[$status->value] ?? 0,
                'url' => route('inquiry.index', ['status' => $status->value]),
            ], array_values(array_filter(ProcessStatus::cases(), fn (ProcessStatus $status): bool => $status !== ProcessStatus::Completed))),
            'tasks' => self::tasks([
                self::task('newOrders', 'New job orders to start', $newOrders, $newRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Received', $inquiry->process_status_changed_at)), route('inquiry.index', ['status' => ProcessStatus::OrderReceived->value])),
                self::task('overdue', 'Overdue jobs', $overdue, $overdueRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Due', $inquiry->schedule?->arrival_at)), route('inquiry.index')),
                self::task('stuck', 'On hold or delayed', $stuck, $stuckRows->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, $inquiry->process_status?->label() ?? '', $inquiry->process_status_changed_at)), route('inquiry.index')),
                self::countTask('backJobs', 'Back jobs waiting on you', $backJobs ?? 0, route('backlog.index', ['status' => 'mine'])),
            ]),
            'upcoming' => $this->overview->deadlinesAhead($user, $now, $timezone, self::ROWS)
                ->map(fn (Inquiry $inquiry): array => self::inquiryRow($inquiry, 'Due', $inquiry->schedule?->arrival_at))
                ->values()
                ->all(),
            'insights' => [
                $onTime,
                $this->speed($range, [
                    ['completed', 'Days from won to completed', fn (OverviewRange $span): ?float => $this->insights->daysWonToCompleted($user, $span)],
                ]),
            ],
        ];
    }

    // --- Technical ---------------------------------------------------------

    /** @return array<string, mixed> */
    private function technical(User $user, CarbonImmutable $now): array
    {
        $timezone = ScheduleService::timezone();
        [$open, $dueSoon, $rows] = $this->overview->openAssigned($user, $now, $timezone, self::ROWS * 2);
        $chats = $this->conversations->unreadGroupsFor($user, self::ROWS);

        return [
            'kind' => 'technical',
            'title' => 'Your inquiries',
            'note' => 'The inquiries you are assigned to, and their group chats.',
            'figures' => [
                self::now('open', 'Assigned inquiries', $open, 'count', 'Still open.', route('inquiry.index')),
                self::now('dueSoon', 'Due within '.DueStatus::DUE_SOON_DAYS.' days', $dueSoon, 'count', 'Or overdue.'),
                self::now('unread', 'Chats to answer', $chats->count(), 'count', 'Group chats with messages you have not read.', route('inbox.index'), emphasis: true),
            ],
            'tasks' => self::tasks([
                self::task('chats', 'Group chats waiting for you', $chats->count(), $chats->map(fn (Conversation $chat): array => [
                    'title' => $chat->name ?? ($chat->inquiry_id === null ? 'Group chat' : $chat->inquiry->reference),
                    'detail' => ($unread = (int) $chat->getAttribute('unread_count')).($unread === 1 ? ' unread message' : ' unread messages'),
                    'at' => self::iso($chat->getAttribute('last_activity_at')),
                    'url' => route('inbox.index', ['conversation' => $chat->id]),
                ]), route('inbox.index')),
            ], keepEmpty: true),
            'inquiries' => $rows->map(fn (Inquiry $inquiry): array => [
                ...self::inquiryRow($inquiry, 'Due', $inquiry->schedule?->arrival_at),
                'status' => InquiryStatus::tryFrom((string) $inquiry->getAttribute('display_status'))?->label(),
            ])->values()->all(),
            'upcoming' => $this->overview->upcomingVisits($user, $now, self::AHEAD_DAYS, self::ROWS)->map(self::visitRow(...))->values()->all(),
        ];
    }

    // --- Owner and admin -----------------------------------------------------

    /**
     * `$reader` sees every inquiry (the owner or the admin), so the totals are the studio's.
     *
     * @return array<string, mixed>
     */
    private function team(User $reader, OverviewRange $range, CarbonImmutable $now): array
    {
        $previousRange = $range->previous();
        $current = $this->overview->salesResults(null, $range);
        $previous = $this->overview->salesResults(null, $previousRange);
        $cash = $this->reports->cash($reader, $range->from, $range->to);
        $cashBefore = $this->reports->cash($reader, $previousRange->from, $previousRange->to);
        $statuses = $this->overview->pipelineByStatus();
        $open = self::atStatuses($this->overview->salesPipeline(null), ...OverviewRepository::UNDECIDED);
        $overdue = $this->overview->dueCounts(null, $now, $range->timezone)['overdue'];
        [$refunds] = $this->overview->forRefund(null, 0);
        // An owner's are those sales asked them to approve; the admin's, every one.
        $owner = $reader->hasRole(Role::Owner->value) ? $reader : null;
        [$toApprove, $approvalRows] = $this->overview->pendingQuotationApprovals(self::ROWS, $owner);

        return [
            'kind' => 'team',
            'title' => 'The studio',
            'note' => 'Every inquiry, and each person\'s share.',
            'figures' => [
                self::figure('won', 'Won', $current['won'], 'count', $previous['won']),
                self::figure('value', 'Value won', $current['value'], 'money', $previous['value'], self::unbilled($current['unbilled'])),
                self::figure('closing', 'Closing rate', self::rate($current['won'], $current['lost']), 'percent', self::rate($previous['won'], $previous['lost'])),
                self::figure('collected', 'Collected', $cash['payments'], 'money', $cashBefore['payments']),
                self::now('toCollect', 'To collect', $this->reports->balanceToCollect($reader)['total'], 'money', 'Balances on won contracts.', emphasis: true),
                self::now('openPipeline', 'Open pipeline', $open['total'], 'money', $open['count'].($open['count'] === 1 ? ' open inquiry.' : ' open inquiries.')),
                self::now('activeJobs', 'Active jobs', array_sum($this->overview->processCounts($reader)), 'count', 'With logistics.'),
                self::now('overdue', 'Overdue jobs', $overdue, 'count', 'Past their deadline.'),
            ],
            'marketingTeam' => $this->overview->staff(Role::Marketing)->map(function (User $marketer) use ($range): array {
                $results = $this->overview->marketingResults($marketer, $range);

                return [
                    'id' => $marketer->id,
                    'name' => $marketer->name,
                    'newLeads' => $results['newLeads'],
                    'won' => $results['won'],
                    'lost' => $results['lost'],
                    'closing' => self::rate($results['won'], $results['lost']),
                    'sold' => $results['sold'],
                    'soldValue' => $results['soldValue'],
                ];
            })->values()->all(),
            'salesTeam' => $this->overview->staff(Role::Sales)->map(function (User $rep) use ($range): array {
                $results = $this->overview->salesResults($rep, $range);
                $pipeline = $this->overview->salesPipeline($rep);

                return [
                    'id' => $rep->id,
                    'name' => $rep->name,
                    'won' => $results['won'],
                    'value' => $results['value'],
                    'lost' => $results['lost'],
                    'closing' => self::rate($results['won'], $results['lost']),
                    'open' => array_sum(array_column($pipeline, 'count')),
                    'openValue' => number_format(array_sum(array_map(fn (array $row): float => (float) $row['total'], $pipeline)), 2, '.', ''),
                ];
            })->values()->all(),
            'pipeline' => array_map(fn (InquiryStatus $status): array => [
                'status' => $status->value,
                'label' => $status->label(),
                'count' => $statuses[$status->value] ?? 0,
                'url' => route('inquiry.index', ['status' => $status->value]),
            ], array_values(array_filter(InquiryStatus::cases(), fn (InquiryStatus $status): bool => $status !== InquiryStatus::Won))),
            'trend' => $this->salesTrend(null, $range),
            'tasks' => self::tasks([
                // Each opens the page it waits on, where the owner approves or rejects it.
                self::task('quotations', $owner === null ? 'Quotations to approve' : 'Quotations awaiting your approval', $toApprove, $approvalRows->map(self::approvalRow(...)), $owner === null ? route('inquiry.index') : route('inquiry.index', ['status' => EloquentInquiryRepository::AWAITING_MY_APPROVAL])),
                self::countTask('overdue', 'Overdue jobs', $overdue, route('inquiry.index')),
                self::countTask('refunds', 'Refunds pending', $refunds, route('inquiry.index', ['status' => InquiryStatus::ForRefund->value])),
                self::countTask('stale', 'Open inquiries with no movement for '.OverviewRepository::STALE_DAYS.'+ days', $this->overview->staleInquiries($now), route('inquiry.index')),
            ]),
            'insights' => [
                $this->funnel('reader', null, $range, withMarketing: true),
                $this->onTime(null, $range),
                $this->speed($range, [
                    ['quote', 'Days to first quote', fn (OverviewRange $span): ?float => $this->insights->daysToFirstQuote('reader', null, $span)],
                    ['completed', 'Days from won to completed', fn (OverviewRange $span): ?float => $this->insights->daysWonToCompleted(null, $span)],
                    ['paid', 'Days from won to fully paid', fn (OverviewRange $span): ?float => $this->insights->daysWonToPaid(null, $span)],
                ]),
                $this->ageing($reader, $now),
                $this->byService(null, $range),
                $this->quotes(null, $range),
                $this->visits(null, $range, $now),
                $this->sources(null, $range),
                $this->popular(null, $range),
            ],
        ];
    }

    // --- Insights ------------------------------------------------------------

    /**
     * Of the inquiries received within the dates, how far each has got by
     * now. A sales rep's start at sales, so they have no "passed to sales".
     *
     * @param  'rep'|'marketer'|'reader'  $as
     * @return array<string, mixed>
     */
    private function funnel(string $as, ?User $user, OverviewRange $range, bool $withMarketing): array
    {
        $counts = $this->insights->funnel($as, $user, $range);
        $steps = [
            'received' => $as === 'rep' ? 'Inquiries' : 'Inquiries received',
            'passed' => 'Passed to sales',
            'quoted' => 'Quoted',
            'won' => 'Won',
            'paid' => 'Payment received',
            'completed' => 'Completed',
        ];

        if (! $withMarketing) {
            unset($steps['passed']);
        }

        return [
            'kind' => 'funnel',
            'title' => 'Funnel',
            'note' => 'Of the inquiries received within the dates, how far each has got by today.',
            'steps' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'count' => $counts[$key]], array_keys($steps), array_values($steps)),
        ];
    }

    /**
     * How long things take, each against as many days before.
     *
     * @param  list<array{0: string, 1: string, 2: \Closure(OverviewRange): (float|null), 3?: string}>  $measures
     * @return array<string, mixed>
     */
    private function speed(OverviewRange $range, array $measures): array
    {
        return [
            'kind' => 'speed',
            'title' => 'Speed',
            'note' => 'Averages over what happened within the dates.',
            'figures' => array_map(fn (array $measure): array => self::figure($measure[0], $measure[1], $measure[2]($range), $measure[3] ?? 'days', $measure[2]($range->previous())), $measures),
        ];
    }

    /** @return array<string, mixed> */
    private function onTime(?User $reader, OverviewRange $range): array
    {
        $current = $this->insights->onTime($reader, $range);
        $previous = $this->insights->onTime($reader, $range->previous());
        $rate = fn (array $row): ?int => $row['completed'] === 0 ? null : (int) round($row['onTime'] * 100 / $row['completed']);

        return [
            'kind' => 'onTime',
            'title' => 'Delivered on time',
            'note' => 'Jobs completed within the dates, on or before the date they were needed by.',
            'figures' => [
                self::figure('rate', 'On time', $rate($current), 'percent', $rate($previous)),
                self::figure('completed', 'Completed', $current['completed'], 'count', $previous['completed']),
                self::figure('late', 'Late', $current['completed'] - $current['onTime'], 'count', $previous['completed'] - $previous['onTime']),
                self::figure('daysLate', 'Average days late', $current['averageDaysLate'], 'days', $previous['averageDaysLate']),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function byService(?User $rep, OverviewRange $range): array
    {
        return [
            'kind' => 'byService',
            'title' => 'By service',
            'note' => 'Won and lost within the dates, by what the client asked for.',
            'rows' => array_map(fn (array $row): array => [...$row, 'closing' => self::rate($row['won'], $row['lost'])], $this->insights->byService($rep, $range)),
        ];
    }

    /** @return array<string, mixed> */
    private function sources(?User $marketer, OverviewRange $range): array
    {
        $channels = $this->insights->channels($marketer, $range);

        return [
            'kind' => 'sources',
            'title' => 'Where inquiries come from',
            'note' => 'Inquiries received within the dates.',
            'channels' => [
                ['key' => 'online', 'label' => 'Sent by the client online', 'count' => $channels['online']],
                ['key' => 'staff', 'label' => 'Opened by staff for a client', 'count' => $channels['staff']],
                ['key' => 'walkIn', 'label' => 'Walk-in', 'count' => $channels['walkIn']],
            ],
            'places' => $this->insights->places($marketer, $range, 8),
        ];
    }

    /** @return array<string, mixed> */
    private function quotes(?User $rep, OverviewRange $range): array
    {
        $current = $this->insights->quotes($rep, $range);
        $previous = $this->insights->quotes($rep, $range->previous());

        return [
            'kind' => 'quotes',
            'title' => 'Quotes on won deals',
            'note' => 'Deals won within the dates. The contract is compared with the last quote sent.',
            'figures' => [
                self::figure('averageQuotes', 'Quotes per win', $current['averageQuotes'], 'decimal', $previous['averageQuotes']),
                self::figure('revised', 'Won after a revision', $current['revised'], 'count', $previous['revised'], $current['won'] > 0 ? "Of {$current['won']} won." : null),
                self::figure('contractVsQuote', 'Contract vs quote', $current['contractVsQuote'], 'signedPercent', $previous['contractVsQuote'], 'Average difference.'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function visits(?User $reader, OverviewRange $range, CarbonImmutable $now): array
    {
        $current = $this->insights->visitOutcomes($reader, $range, $now);
        $previous = $this->insights->visitOutcomes($reader, $range->previous(), $now);
        $rate = fn (array $row): ?int => ($held = $row['attended'] + $row['expired'] + $row['cancelled']) === 0 ? null : (int) round($row['attended'] * 100 / $held);

        return [
            'kind' => 'visits',
            'title' => 'Visits',
            'note' => 'Visits due within the dates, up to today.',
            'figures' => [
                self::figure('attended', 'Attended', $current['attended'], 'count', $previous['attended']),
                self::figure('rate', 'Attended rate', $rate($current), 'percent', $rate($previous), 'Of those attended, expired or cancelled.'),
                self::figure('missed', 'Expired or cancelled', $current['expired'] + $current['cancelled'], 'count', $previous['expired'] + $previous['cancelled']),
                self::figure('ledToWin', 'Led to a win', $current['ledToWin'], 'count', $previous['ledToWin'], 'Attended visits whose client went on to win an inquiry.'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function ageing(User $reader, CarbonImmutable $now): array
    {
        $labels = ['0-30' => '0–30 days', '31-60' => '31–60 days', '61-90' => '61–90 days', '90+' => 'Over 90 days'];

        return [
            'kind' => 'ageing',
            'title' => 'Owed, by age',
            'note' => 'What is still to collect, by how long ago the deal was won. As of today.',
            'buckets' => array_map(fn (array $bucket): array => [...$bucket, 'label' => $labels[$bucket['bucket']]], $this->insights->ageing($reader, $now)),
        ];
    }

    /** @return array<string, mixed> */
    private function popular(?User $marketer, OverviewRange $range): array
    {
        return [
            'kind' => 'popular',
            'title' => 'Most asked for',
            'note' => 'Stones and brands in the inquiries received within the dates, and how many of those inquiries were won.',
            'stones' => $this->insights->topStones($marketer, $range, 8),
            'brands' => $this->insights->topBrands($marketer, $range, 8),
        ];
    }

    /**
     * The admin's own: who uses Regray and what the catalogue offers.
     *
     * @return array<string, mixed>
     */
    private function admin(OverviewRange $range, CarbonImmutable $now): array
    {
        [$bookings] = $this->overview->bookingsToAssign(null, 0);
        $accounts = $this->overview->accountCounts($now);
        $byRole = $this->overview->staffByRole();
        $catalogue = $this->overview->catalogueCounts();
        arsort($byRole);

        return [
            'kind' => 'admin',
            'title' => 'Accounts and catalogue',
            'note' => 'Who uses Regray, and what the catalogue offers.',
            'figures' => [
                self::figure('newClients', 'New client sign-ups', $this->overview->newClients($range), 'count', $this->overview->newClients($range->previous())),
                self::figure('staffAdded', 'Staff added', $this->overview->staffAdded($range), 'count', $this->overview->staffAdded($range->previous())),
                self::now('canSignIn', 'Can sign in', $accounts['canSignIn'], 'count', 'Active, not archived.', group: 'Accounts'),
                self::now('clients', 'Clients', $accounts['clients'], 'count', 'Client accounts.', group: 'Accounts'),
                self::now('staff', 'Staff', $accounts['staff'], 'count', 'Across '.count($byRole).(count($byRole) === 1 ? ' role.' : ' roles.'), route('accounts.index'), 'Accounts'),
                self::now('activeThisWeek', 'Active this week', $accounts['activeThisWeek'], 'count', 'Used Regray in the last 7 days.', group: 'Accounts'),
                self::now('inactive', 'Deactivated or archived', $accounts['inactive'], 'count', 'Cannot sign in.', group: 'Accounts'),
                self::now('unverified', 'Unverified e-mails', $accounts['unverified'], 'count', 'Clients yet to confirm.', group: 'Accounts'),
                self::now('stones', 'Stones', $catalogue['stones'], 'count', 'Active.', route('products.index'), 'Catalogue'),
                self::now('brands', 'Brands', $catalogue['brands'], 'count', 'Active.', route('dashboard.brands.index'), 'Catalogue'),
                self::now('furniture', 'Furniture', $catalogue['furniture'], 'count', 'Active.', route('products.index'), 'Catalogue'),
                self::now('services', 'Services', $catalogue['services'], 'count', 'Offered on Inquire.', route('services.index'), 'Catalogue'),
                self::now('showcases', 'Showcases', $catalogue['showcases'], 'count', 'Published.', route('showcases.index'), 'Catalogue'),
            ],
            'staffByRole' => array_map(fn (string $role, int $count): array => [
                'status' => $role,
                'label' => Role::from($role)->label() ?? 'Admin',
                'count' => $count,
                'url' => route('accounts.index'),
            ], array_keys($byRole), array_values($byRole)),
            'tasks' => self::tasks([
                self::countTask('support', 'Support chats nobody has claimed', $this->overview->unclaimedSupportChats(), route('inbox.index')),
                self::countTask('assign', 'Bookings waiting for a sales member', $bookings, route('schedule.index')),
            ]),
        ];
    }

    // --- Service coordinator -------------------------------------------------

    /**
     * The coordinator's back jobs: the after-sales of the closed projects
     * they coordinate, and what waits on them (BackJob::waitingStatusesFor()).
     *
     * @return array<string, mixed>
     */
    private function coordinator(User $coordinator, OverviewRange $range, CarbonImmutable $now): array
    {
        $byStatus = $this->overview->backJobsByStatus($coordinator);
        $count = fn (BackJobStatus ...$statuses): int => array_sum(array_map(fn (BackJobStatus $status): int => $byStatus[$status->value] ?? 0, $statuses));
        $current = $this->overview->backJobResults($coordinator, $range);
        $previous = $this->overview->backJobResults($coordinator, $range->previous());
        $toApprove = $count(BackJobStatus::ScheduleProposed);
        $toHandOff = $count(BackJobStatus::ForLogistics);
        $mine = route('backlog.index', ['status' => 'mine']);
        $group = fn (string $key, string $label, BackJobStatusGroup $group, string $note): array => self::now($key, $label, $count(...$group->statuses()), 'count', $note, route('backlog.index', ['status' => $group->value]));

        return [
            'kind' => 'coordinator',
            'title' => 'Your back jobs',
            'note' => 'The after-sales of the closed projects you coordinate.',
            'figures' => [
                self::figure('logged', 'Back jobs logged', $current['logged'], 'count', $previous['logged']),
                self::figure('completed', 'Back jobs completed', $current['completed'], 'count', $previous['completed']),
                self::now('needsAction', 'Needs your action', $toApprove + $toHandOff, 'count', 'Schedules to approve, back jobs to hand over.', $mine, emphasis: true),
                $group('open', 'Open', BackJobStatusGroup::Open, 'Waiting on scope, a quote, payment or you.'),
                $group('scheduling', 'Scheduling', BackJobStatusGroup::Scheduling, 'With logistics, getting a visit date.'),
                $group('inProgress', 'In progress', BackJobStatusGroup::InProgress, 'Being worked.'),
                self::now('projects', 'Projects you coordinate', $this->overview->coordinatedProjects($coordinator), 'count', 'Closed inquiries.'),
            ],
            'tasks' => self::tasks([
                self::countTask('approve', 'Visit schedules to approve', $toApprove, $mine),
                self::countTask('handOff', 'Back jobs to hand to logistics', $toHandOff, $mine),
            ]),
            'upcoming' => $this->backJobs->approvedVisitsBetween($coordinator, $now, $now->addDays(self::AHEAD_DAYS))
                ->take(self::ROWS)
                ->map(fn (BackJobSchedule $visit): array => [
                    'title' => $visit->backJob->reference.' · '.$visit->backJob->title,
                    'detail' => $visit->backJob->inquiry->reference.' · '.self::clientName($visit->backJob->inquiry),
                    'at' => self::iso($visit->starts_at),
                    'atLabel' => 'Visit',
                    'url' => route('backlog.show', $visit->backJob->reference),
                ])
                ->values()
                ->all(),
        ];
    }

    /** @return list<array{id: int, name: string, role: string}> */
    private function viewAsOptions(): array
    {
        $options = [];

        foreach ([Role::Owner, Role::Inspector, Role::Marketing, Role::Sales, Role::Accounting, Role::Logistics, Role::ServiceCoordinator, Role::Technical] as $role) {
            foreach ($this->overview->staff($role) as $user) {
                $options[] = ['id' => $user->id, 'name' => $user->name, 'role' => (string) $role->label()];
            }
        }

        return $options;
    }

    // --- Shapes --------------------------------------------------------------

    /**
     * The roles this person has, in the order their sections are shown.
     *
     * @return list<Role>
     */
    private static function roles(User $user): array
    {
        $names = $user->getRoleNames()->all();

        return array_values(array_filter(
            [Role::Admin, Role::Owner, Role::Inspector, Role::Marketing, Role::Sales, Role::Accounting, Role::Logistics, Role::ServiceCoordinator, Role::Technical],
            fn (Role $role): bool => in_array($role->value, $names, true),
        ));
    }

    /** won ÷ (won + lost), as a whole percent; null when nothing was decided. */
    private static function rate(int $won, int $lost): ?int
    {
        return $won + $lost === 0 ? null : (int) round($won * 100 / ($won + $lost));
    }

    /**
     * One number card. `dated` false is a figure as of now, which the dates
     * leave alone: the page shows it under "Right now", or "Right now ·
     * {group}". `url` makes the card a link to the list it counts;
     * `emphasis` sets the section's headline card apart.
     *
     * @return array{key: string, label: string, value: int|float|string|null, format: string, previous: int|float|string|null, note: string|null, dated: bool, group: string|null, url: string|null, emphasis: bool}
     */
    private static function figure(string $key, string $label, int|float|string|null $value, string $format, int|float|string|null $previous, ?string $note = null, bool $dated = true, ?string $group = null, ?string $url = null, bool $emphasis = false): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'format' => $format, 'previous' => $previous, 'note' => $note, 'dated' => $dated, 'group' => $group, 'url' => $url, 'emphasis' => $emphasis];
    }

    /**
     * A card as of now, with nothing to compare it with.
     *
     * @return array{key: string, label: string, value: int|float|string|null, format: string, previous: int|float|string|null, note: string|null, dated: bool, group: string|null, url: string|null, emphasis: bool}
     */
    private static function now(string $key, string $label, int|float|string|null $value, string $format, ?string $note = null, ?string $url = null, ?string $group = null, bool $emphasis = false): array
    {
        return self::figure($key, $label, $value, $format, null, $note, false, $group, $url, $emphasis);
    }

    /**
     * How many open deals are at these sales statuses, and their quoted total.
     *
     * @param  array<string, array{count: int, total: string}>  $pipeline  OverviewRepository::salesPipeline()
     * @return array{count: int, total: string}
     */
    private static function atStatuses(array $pipeline, SalesStatus ...$statuses): array
    {
        $rows = array_map(fn (SalesStatus $status): array => $pipeline[$status->value] ?? ['count' => 0, 'total' => '0.00'], $statuses);

        return [
            'count' => array_sum(array_column($rows, 'count')),
            'total' => number_format(array_sum(array_map(fn (array $row): float => (float) $row['total'], $rows)), 2, '.', ''),
        ];
    }

    /** "₱842,000 quoted", or null when nothing is quoted yet. */
    private static function quotedNote(string $total): ?string
    {
        return self::moneyNote($total, 'quoted');
    }

    /** "₱880,000 billed", or null for nothing. */
    private static function moneyNote(string $total, string $what): ?string
    {
        return (float) $total > 0 ? '₱'.number_format((float) $total).' '.$what : null;
    }

    /** "+ ₱50,000 quoted, not billed yet", or null when every win is billed. */
    private static function unbilled(string $amount): ?string
    {
        return (float) $amount > 0 ? '+ ₱'.number_format((float) $amount).' quoted, not billed yet' : null;
    }

    /**
     * @template TRow of array<string, mixed>
     *
     * @param  BaseCollection<int, TRow>  $rows
     * @return array{key: string, label: string, count: int, items: list<TRow>, url: string}
     */
    private static function task(string $key, string $label, int $count, BaseCollection $rows, string $url): array
    {
        return ['key' => $key, 'label' => $label, 'count' => $count, 'items' => array_values($rows->all()), 'url' => $url];
    }

    /**
     * A to-do shown as a count, with no rows.
     *
     * @return array{key: string, label: string, count: int, items: list<array<string, mixed>>, url: string}
     */
    private static function countTask(string $key, string $label, int $count, string $url): array
    {
        return ['key' => $key, 'label' => $label, 'count' => $count, 'items' => [], 'url' => $url];
    }

    /**
     * The to-dos with something in them; all of them when `keepEmpty`, so a
     * short list still says there is nothing waiting.
     *
     * @param  list<array{key: string, label: string, count: int, items: list<array<string, mixed>>, url: string}>  $tasks
     * @return list<array{key: string, label: string, count: int, items: list<array<string, mixed>>, url: string}>
     */
    private static function tasks(array $tasks, bool $keepEmpty = false): array
    {
        return $keepEmpty ? $tasks : array_values(array_filter($tasks, fn (array $task): bool => $task['count'] > 0));
    }

    /** @return array{title: string, detail: string, at: string|null, atLabel: string, url: string} */
    private static function approvalRow(QuotationApproval $approval): array
    {
        $backJob = $approval->backJob;

        return [
            'title' => $backJob !== null ? $backJob->reference.' · '.$backJob->title : $approval->inquiry->reference.' · '.self::clientName($approval->inquiry),
            'detail' => self::peso($approval->quoted_total).' · by '.($approval->requestedBy->name ?? 'a former staff member'),
            'at' => self::iso($approval->requested_at),
            'atLabel' => 'Submitted',
            'url' => $backJob !== null ? route('backlog.show', $backJob->reference) : route('inquiry.show', $approval->inquiry->reference),
        ];
    }

    /** @return array{title: string, detail: string, at: string|null, atLabel: string, url: string} */
    private static function inquiryRow(Inquiry $inquiry, string $atLabel, mixed $at): array
    {
        return [
            'title' => $inquiry->reference.' · '.self::clientName($inquiry),
            'detail' => $inquiry->serviceLabel() ?? $inquiry->name,
            'at' => self::iso($at),
            'atLabel' => $atLabel,
            'url' => route('inquiry.show', $inquiry->reference),
        ];
    }

    /** @return array{title: string, detail: string, at: string|null, atLabel: string, url: string} */
    private static function visitRow(Schedule $visit): array
    {
        return [
            'title' => $visit->clientRecord->full_name ?? $visit->client->name ?? $visit->title,
            'detail' => $visit->title,
            'at' => self::iso($visit->arrival_at),
            // "Visit", or what else was booked: "Installation", "Delivery".
            'atLabel' => $visit->kind?->isForOrder() ? $visit->kind->label() : 'Visit',
            'url' => route('schedule.index'),
        ];
    }

    private static function clientName(Inquiry $inquiry): string
    {
        return $inquiry->clientRecord->full_name ?? $inquiry->client->name ?? '—';
    }

    private static function peso(string $amount): string
    {
        return '₱'.number_format((float) $amount, 2);
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->toIso8601String();
    }
}
