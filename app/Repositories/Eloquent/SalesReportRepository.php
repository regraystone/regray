<?php

namespace App\Repositories\Eloquent;

use App\Enums\BackJobHistoryTrack;
use App\Enums\BackJobScope;
use App\Enums\InquiryStatusTrack;
use App\Enums\SalesStatus;
use App\Models\BackJob;
use App\Models\BackJobPayment;
use App\Models\Inquiry;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Repositories\Contracts\SalesReportRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Sums are cast to numeric(14,2) so an empty one reads "0.00", like every
 * other amount the page shows.
 *
 * Every figure counts the out-of-scope back jobs of the inquiries the reader
 * sees with the inquiries: each is a sale of its own, quoted, won, billed
 * and paid apart from its inquiry (BackJob, back_job_payments). A cancelled
 * back job counts nowhere; one is only ever cancelled before money is in.
 * Rewards points and each rep's credit (OverviewRepository) stay the
 * inquiries' alone.
 */
class SalesReportRepository implements SalesReportRepositoryInterface
{
    /** A sum of money, "0.00" when there is nothing to add. */
    private const SUM = 'coalesce(sum(%s), 0)::numeric(14,2)';

    /** The line back jobs are counted under in Contract value by service. */
    public const BACK_JOBS = 'Back jobs';

    /** The sales statuses of an inquiry sales has not decided on yet. */
    private const UNDECIDED = [SalesStatus::Negotiation, SalesStatus::SiteVisited, SalesStatus::OnHold, SalesStatus::Quoted, SalesStatus::Revision];

    /** @return array{count: int, total: string} */
    public function contractsWon(User $user, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $inquiries = $this->wonIn($user, $from, $to)
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'inquiries.contract_total').' as total')
            ->toBase()
            ->first();
        $backJobs = $this->backJobsWonIn($user, $from, $to)
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'back_jobs.contract_total').' as total')
            ->toBase()
            ->first();

        return self::added($inquiries, $backJobs);
    }

    public function rejectedCount(User $user, ?CarbonImmutable $from, CarbonImmutable $to): int
    {
        $inquiries = DB::table('inquiry_status_history')
            ->where('track', InquiryStatusTrack::Sales->value)
            ->where('to_status', SalesStatus::Rejected->value)
            ->whereIn('inquiry_id', $this->visible($user))
            ->when($from !== null, fn (QueryBuilder $query) => $query->where('changed_at', '>=', $from))
            ->where('changed_at', '<=', $to)
            ->distinct()
            ->count('inquiry_id');

        $backJobs = DB::table('back_job_status_history')
            ->where('track', BackJobHistoryTrack::Sales->value)
            ->where('to_status', SalesStatus::Rejected->value)
            ->whereIn('back_job_id', $this->backJobs($user)->select('back_jobs.id'))
            ->when($from !== null, fn (QueryBuilder $query) => $query->where('changed_at', '>=', $from))
            ->where('changed_at', '<=', $to)
            ->distinct()
            ->count('back_job_id');

        return $inquiries + $backJobs;
    }

    /** @return array{payments: string, paymentsCount: int, refunds: string, refundsCount: int, net: string} */
    public function cash(User $user, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->transactions($user)
            ->when($from !== null, fn (Builder $query) => $query->where('received_at', '>=', $from))
            ->where('received_at', '<=', $to)
            ->selectRaw(sprintf(self::SUM, "case when kind = 'payment' then amount end").' as payments')
            ->selectRaw("count(*) filter (where kind = 'payment') as payments_count")
            ->selectRaw(sprintf(self::SUM, "case when kind = 'refund' then amount end").' as refunds')
            ->selectRaw("count(*) filter (where kind = 'refund') as refunds_count")
            ->selectRaw(sprintf(self::SUM, "case when kind = 'payment' then amount else -amount end").' as net')
            ->toBase()
            ->first();
        // A back job's payments: it has no refunds.
        $backJobs = $this->backJobPayments($user)
            ->when($from !== null, fn (Builder $query) => $query->where('back_job_payments.received_at', '>=', $from))
            ->where('back_job_payments.received_at', '<=', $to)
            ->selectRaw(sprintf(self::SUM, 'back_job_payments.amount').' as payments, count(*) as payments_count')
            ->toBase()
            ->first();
        $backJobPayments = (string) ($backJobs->payments ?? '0.00');

        return [
            'payments' => self::plus((string) ($row->payments ?? '0.00'), $backJobPayments),
            'paymentsCount' => (int) ($row->payments_count ?? 0) + (int) ($backJobs->payments_count ?? 0),
            'refunds' => (string) ($row->refunds ?? '0.00'),
            'refundsCount' => (int) ($row->refunds_count ?? 0),
            'net' => self::plus((string) ($row->net ?? '0.00'), $backJobPayments),
        ];
    }

    /** @return array<string, array{payments: string, refunds: string}> */
    public function cashByMonth(User $user, CarbonImmutable $from, string $timezone): array
    {
        $rows = $this->transactions($user)
            ->where('received_at', '>=', $from)
            ->selectRaw("to_char(received_at at time zone ?, 'YYYY-MM') as month", [$timezone])
            ->selectRaw(sprintf(self::SUM, "case when kind = 'payment' then amount end").' as payments')
            ->selectRaw(sprintf(self::SUM, "case when kind = 'refund' then amount end").' as refunds')
            ->groupBy('month')
            ->toBase()
            ->get();

        $months = [];

        foreach ($rows as $row) {
            $months[(string) $row->month] = ['payments' => (string) $row->payments, 'refunds' => (string) $row->refunds];
        }

        $backJobRows = $this->backJobPayments($user)
            ->where('back_job_payments.received_at', '>=', $from)
            ->selectRaw("to_char(back_job_payments.received_at at time zone ?, 'YYYY-MM') as month", [$timezone])
            ->selectRaw(sprintf(self::SUM, 'back_job_payments.amount').' as payments')
            ->groupBy('month')
            ->toBase()
            ->get();

        foreach ($backJobRows as $row) {
            $month = $months[(string) $row->month] ?? ['payments' => '0.00', 'refunds' => '0.00'];
            $months[(string) $row->month] = ['payments' => self::plus($month['payments'], (string) $row->payments), 'refunds' => $month['refunds']];
        }

        ksort($months);

        return $months;
    }

    /** @return list<array{service: string, count: int, total: string}> */
    public function contractsByService(User $user, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->wonIn($user, $from, $to)
            // Under its first project's service: the contract is the inquiry's, and counted once.
            ->join('inquiry_projects as first_project', fn ($join) => $join->on('first_project.inquiry_id', '=', 'inquiries.id')->where('first_project.sort_order', 0))
            ->join('services', 'services.id', '=', 'first_project.service_id')
            // Each application on its own line: "Slab Supply and Installation · Flooring".
            ->leftJoin('services as applications', 'applications.id', '=', 'first_project.application_id')
            ->groupByRaw("concat_ws(' · ', services.name, applications.name)")
            ->selectRaw("concat_ws(' · ', services.name, applications.name) as service, count(*) as count, ".sprintf(self::SUM, 'inquiries.contract_total').' as total')
            ->orderByDesc('total')
            ->orderBy('service')
            ->toBase()
            ->get();

        $services = [];

        foreach ($rows as $row) {
            $services[] = ['service' => (string) $row->service, 'count' => (int) $row->count, 'total' => (string) $row->total];
        }

        // Back jobs on a line of their own: after-sales work, not a service the client chose.
        $backJobs = $this->backJobsWonIn($user, $from, $to)
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'back_jobs.contract_total').' as total')
            ->toBase()
            ->first();

        if ((int) ($backJobs->count ?? 0) > 0) {
            $services[] = ['service' => self::BACK_JOBS, 'count' => (int) $backJobs->count, 'total' => (string) $backJobs->total];
            usort($services, fn (array $a, array $b): int => [(float) $b['total'], $a['service']] <=> [(float) $a['total'], $b['service']]);
        }

        return $services;
    }

    /** @return array<string, array{count: int, total: string}> */
    public function byPaymentStatus(User $user): array
    {
        $rows = Inquiry::query()
            ->visibleTo($user)
            ->whereNotNull('payment_status')
            ->groupBy('payment_status')
            ->selectRaw('payment_status, count(*) as count, '.sprintf(self::SUM, 'contract_total').' as total')
            ->toBase()
            ->get();

        $backJobRows = $this->backJobs($user)
            ->whereNotNull('back_jobs.payment_status')
            ->groupBy('back_jobs.payment_status')
            ->selectRaw('back_jobs.payment_status, count(*) as count, '.sprintf(self::SUM, 'back_jobs.contract_total').' as total')
            ->toBase()
            ->get();

        $statuses = [];

        foreach ([...$rows, ...$backJobRows] as $row) {
            $status = $statuses[(string) $row->payment_status] ?? ['count' => 0, 'total' => '0.00'];
            $statuses[(string) $row->payment_status] = ['count' => $status['count'] + (int) $row->count, 'total' => self::plus($status['total'], (string) $row->total)];
        }

        return $statuses;
    }

    /** @return array{count: int, total: string} */
    public function openQuotes(User $user): array
    {
        $row = Inquiry::query()
            ->visibleTo($user)
            ->whereNotNull('quoted_total')
            ->whereIn('sales_status', array_map(fn (SalesStatus $status): string => $status->value, self::UNDECIDED))
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'quoted_total').' as total')
            ->toBase()
            ->first();
        $backJobs = $this->backJobs($user)
            ->whereNotNull('back_jobs.quoted_total')
            ->whereIn('back_jobs.sales_status', [SalesStatus::Quoted->value, SalesStatus::Revision->value])
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'back_jobs.quoted_total').' as total')
            ->toBase()
            ->first();

        return self::added($row, $backJobs);
    }

    /** @return array{count: int, total: string} */
    public function balanceToCollect(User $user): array
    {
        $row = $this->owing($user)
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'inquiries.contract_total - coalesce(paid.paid_net, 0)').' as total')
            ->toBase()
            ->first();
        $backJobs = $this->backJobsOwing($user)
            ->selectRaw('count(*) as count, '.sprintf(self::SUM, 'back_jobs.contract_total - coalesce(paid.paid, 0)').' as total')
            ->toBase()
            ->first();

        return self::added($row, $backJobs);
    }

    /** @return Collection<int, Inquiry|BackJob> */
    public function largestBalances(User $user, int $limit): Collection
    {
        $inquiries = $this->owing($user)
            ->select('inquiries.*')
            ->selectRaw('coalesce(paid.paid_net, 0)::numeric(14,2) as paid_net')
            ->selectRaw('(inquiries.contract_total - coalesce(paid.paid_net, 0))::numeric(14,2) as balance')
            ->selectRaw('paid.last_payment_at')
            ->with(['clientRecord:id,full_name', 'client:id,name', 'projects:id,inquiry_id,sort_order,name,service_id,application_id', 'projects.service:id,name', 'projects.application:id,name'])
            ->orderByDesc('balance')
            ->orderBy('inquiries.id')
            ->limit($limit)
            ->get();
        $backJobs = $this->backJobsOwing($user)
            ->select('back_jobs.*')
            ->selectRaw('coalesce(paid.paid, 0)::numeric(14,2) as paid_net')
            ->selectRaw('(back_jobs.contract_total - coalesce(paid.paid, 0))::numeric(14,2) as balance')
            ->selectRaw('paid.last_payment_at')
            ->with(['inquiry:id,reference,name,client_id,client_record_id', 'inquiry.clientRecord:id,full_name', 'inquiry.client:id,name'])
            ->orderByDesc('balance')
            ->orderBy('back_jobs.id')
            ->limit($limit)
            ->get();

        /** @var Collection<int, Inquiry|BackJob> $balances */
        $balances = new Collection([...$inquiries->all(), ...$backJobs->all()]);

        return $balances
            ->sortByDesc(fn (Inquiry|BackJob $owing): float => (float) $owing->getAttribute('balance'))
            ->take($limit)
            ->values();
    }

    /** @return Collection<int, PaymentTransaction|BackJobPayment> */
    public function recentTransactions(User $user, int $limit): Collection
    {
        $transactions = $this->transactions($user)
            ->with([
                'inquiry:id,reference,client_id,client_record_id',
                'inquiry.clientRecord:id,full_name',
                'inquiry.client:id,name',
                'recordedBy:id,name',
            ])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        $backJobPayments = $this->backJobPayments($user)
            ->select('back_job_payments.*')
            ->with([
                'backJob:id,reference,title,inquiry_id',
                'backJob.inquiry:id,reference,client_id,client_record_id',
                'backJob.inquiry.clientRecord:id,full_name',
                'backJob.inquiry.client:id,name',
                'recordedBy:id,name',
            ])
            ->orderByDesc('back_job_payments.received_at')
            ->orderByDesc('back_job_payments.id')
            ->limit($limit)
            ->get();

        /** @var Collection<int, PaymentTransaction|BackJobPayment> $recent */
        $recent = new Collection([...$transactions->all(), ...$backJobPayments->all()]);

        return $recent
            ->sortByDesc(fn (PaymentTransaction|BackJobPayment $payment): int => $payment->received_at->getTimestamp())
            ->take($limit)
            ->values();
    }

    /**
     * The ids of the inquiries the reader may see.
     *
     * @return Builder<Inquiry>
     */
    private function visible(User $user): Builder
    {
        return Inquiry::query()->visibleTo($user)->select('inquiries.id');
    }

    /** @return Builder<PaymentTransaction> */
    private function transactions(User $user): Builder
    {
        return PaymentTransaction::query()->whereIn('inquiry_id', $this->visible($user));
    }

    /**
     * The out-of-scope back jobs of the inquiries the reader may see, not
     * cancelled: the only ones with a quote, a contract or payments.
     *
     * @return Builder<BackJob>
     */
    private function backJobs(User $user): Builder
    {
        return BackJob::query()
            ->whereIn('back_jobs.inquiry_id', $this->visible($user))
            ->where('back_jobs.scope', BackJobScope::OutOfScope->value)
            ->whereNull('back_jobs.cancelled_at');
    }

    /** @return Builder<BackJobPayment> */
    private function backJobPayments(User $user): Builder
    {
        return BackJobPayment::query()->whereIn('back_job_payments.back_job_id', $this->backJobs($user)->select('back_jobs.id'));
    }

    /**
     * The back jobs first won in the span, as wonIn() dates an inquiry.
     *
     * @return Builder<BackJob>
     */
    private function backJobsWonIn(User $user, ?CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $firstWon = DB::table('back_job_status_history')
            ->where('track', BackJobHistoryTrack::Sales->value)
            ->where('to_status', SalesStatus::Won->value)
            ->groupBy('back_job_id')
            ->select('back_job_id')
            ->selectRaw('min(changed_at) as won_at');

        return $this->backJobs($user)
            ->joinSub($firstWon, 'won', 'won.back_job_id', '=', 'back_jobs.id')
            ->when($from !== null, fn (Builder $query) => $query->where('won.won_at', '>=', $from))
            ->where('won.won_at', '<=', $to);
    }

    /**
     * The won back jobs that still owe something (`paid.paid`, with
     * `paid.last_payment_at`), as owing() does for an inquiry.
     *
     * @return Builder<BackJob>
     */
    private function backJobsOwing(User $user): Builder
    {
        $paid = DB::table('back_job_payments')
            ->groupBy('back_job_id')
            ->select('back_job_id')
            ->selectRaw('sum(amount) as paid')
            ->selectRaw('max(received_at) as last_payment_at');

        return $this->backJobs($user)
            ->where('back_jobs.sales_status', SalesStatus::Won->value)
            ->whereNotNull('back_jobs.contract_total')
            ->leftJoinSub($paid, 'paid', 'paid.back_job_id', '=', 'back_jobs.id')
            ->whereRaw('back_jobs.contract_total - coalesce(paid.paid, 0) > 0');
    }

    /**
     * Two count-and-total rows added together.
     *
     * @return array{count: int, total: string}
     */
    private static function added(?object $first, ?object $second): array
    {
        return [
            'count' => (int) ($first->count ?? 0) + (int) ($second->count ?? 0),
            'total' => self::plus((string) ($first->total ?? '0.00'), (string) ($second->total ?? '0.00')),
        ];
    }

    /** Two amounts such as "1250.00" added, to the centavo. */
    private static function plus(string $first, string $second): string
    {
        return number_format(((int) round((float) $first * 100) + (int) round((float) $second * 100)) / 100, 2, '.', '');
    }

    /**
     * The visible inquiries sales first marked won in the span: the first
     * `won` of their sales history, so one won, sent back and won again is
     * counted once, when it was first won.
     *
     * @return Builder<Inquiry>
     */
    private function wonIn(User $user, ?CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $firstWon = DB::table('inquiry_status_history')
            ->where('track', InquiryStatusTrack::Sales->value)
            ->where('to_status', SalesStatus::Won->value)
            ->groupBy('inquiry_id')
            ->select('inquiry_id')
            ->selectRaw('min(changed_at) as won_at');

        return Inquiry::query()
            ->visibleTo($user)
            ->joinSub($firstWon, 'won', 'won.inquiry_id', '=', 'inquiries.id')
            ->when($from !== null, fn (Builder $query) => $query->where('won.won_at', '>=', $from))
            ->where('won.won_at', '<=', $to);
    }

    /**
     * The visible inquiries sales has won that still owe something: their
     * contract total is more than what has been paid and not refunded
     * (`paid.paid_net`, with `paid.last_payment_at`).
     *
     * @return Builder<Inquiry>
     */
    private function owing(User $user): Builder
    {
        $paid = PaymentTransaction::query()
            ->groupBy('inquiry_id')
            ->select('inquiry_id')
            ->selectRaw("sum(case when kind = 'payment' then amount else -amount end) as paid_net")
            ->selectRaw("max(case when kind = 'payment' then received_at end) as last_payment_at");

        return Inquiry::query()
            ->visibleTo($user)
            ->where('inquiries.sales_status', SalesStatus::Won->value)
            ->whereNotNull('inquiries.contract_total')
            ->leftJoinSub($paid, 'paid', 'paid.inquiry_id', '=', 'inquiries.id')
            ->whereRaw('inquiries.contract_total - coalesce(paid.paid_net, 0) > 0');
    }
}
