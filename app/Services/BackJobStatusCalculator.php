<?php

namespace App\Services;

use App\Enums\BackJobProcessStatus;
use App\Enums\BackJobScheduleStatus;
use App\Enums\BackJobScope;
use App\Enums\BackJobStatus;
use App\Enums\PaymentStatus;
use App\Enums\SalesStatus;

/**
 * The status a back job is shown at. Pure: the same answers always give the
 * same status. `$schedule` is where its schedules stand: approved when one is
 * approved, else proposed when one waits for the coordinator, else rejected
 * when the last was turned down, else null.
 *
 * The first rule that matches wins:
 * 1. cancelled, once the coordinator withdrew it;
 * 2. declined, when the client turned the quotation down (sales rejected);
 * 3. completed, when logistics completed it;
 * 4. logistics' status while it works it (in progress, on hold, delayed);
 * 5. scheduled, once a visit is approved;
 * 6. schedule proposed, while one waits for the coordinator;
 * 7. schedule rejected, when the coordinator turned the last one down;
 * 8. with logistics, once handed off and nothing proposed yet;
 * 9. for logistics, ready for the coordinator to hand off: in scope, or paid
 *    (partly or in full);
 * 10. awaiting payment, once the client approved the quotation;
 * 11. quoted or revision, while the quotation is out;
 * 12. for quotation, out of scope and not quoted yet;
 * 13. awaiting scope, until sales decides it.
 *
 * SQL is the same rules over the `back_jobs` table, for filtering in the
 * database (the BackJob display-status scopes). The two are tested to agree.
 */
class BackJobStatusCalculator
{
    public static function calculate(
        bool $cancelled,
        ?BackJobScope $scope,
        ?SalesStatus $sales,
        ?PaymentStatus $payment,
        ?BackJobProcessStatus $process,
        bool $handedOff,
        ?BackJobScheduleStatus $schedule,
    ): BackJobStatus {
        return match (true) {
            $cancelled => BackJobStatus::Cancelled,
            $sales === SalesStatus::Rejected => BackJobStatus::Declined,
            $process !== null => BackJobStatus::from($process->value),
            $schedule === BackJobScheduleStatus::Approved => BackJobStatus::Scheduled,
            $schedule === BackJobScheduleStatus::Proposed => BackJobStatus::ScheduleProposed,
            $schedule === BackJobScheduleStatus::Rejected => BackJobStatus::ScheduleRejected,
            $handedOff => BackJobStatus::WithLogistics,
            $scope === BackJobScope::InScope, in_array($payment, [PaymentStatus::Partial, PaymentStatus::FullyPaid], true) => BackJobStatus::ForLogistics,
            $sales === SalesStatus::Won => BackJobStatus::AwaitingPayment,
            $sales === SalesStatus::Quoted => BackJobStatus::Quoted,
            $sales === SalesStatus::Revision => BackJobStatus::Revision,
            $scope === BackJobScope::OutOfScope => BackJobStatus::ForQuotation,
            default => BackJobStatus::AwaitingScope,
        };
    }

    /**
     * Where a back job's schedules stand, as calculate() reads them, from
     * their statuses: approved over proposed over rejected.
     *
     * @param  iterable<BackJobScheduleStatus>  $statuses
     */
    public static function scheduleState(iterable $statuses): ?BackJobScheduleStatus
    {
        $held = [];

        foreach ($statuses as $status) {
            $held[$status->value] = true;
        }

        foreach ([BackJobScheduleStatus::Approved, BackJobScheduleStatus::Proposed, BackJobScheduleStatus::Rejected] as $status) {
            if (isset($held[$status->value])) {
                return $status;
            }
        }

        return null;
    }

    /**
     * The same rules as a CASE expression giving the display status's value.
     * One literal string, with nothing interpolated, so it is safe in raw SQL.
     * Process `completed` is logistics' value and the display value alike, as
     * are in_progress, on_hold and delayed.
     */
    public const SQL = <<<'SQL'
        CASE
            WHEN back_jobs.cancelled_at IS NOT NULL THEN 'cancelled'
            WHEN back_jobs.sales_status = 'rejected' THEN 'declined'
            WHEN back_jobs.process_status IS NOT NULL THEN back_jobs.process_status
            WHEN EXISTS (SELECT 1 FROM back_job_schedules s WHERE s.back_job_id = back_jobs.id AND s.status = 'approved') THEN 'scheduled'
            WHEN EXISTS (SELECT 1 FROM back_job_schedules s WHERE s.back_job_id = back_jobs.id AND s.status = 'proposed') THEN 'schedule_proposed'
            WHEN EXISTS (SELECT 1 FROM back_job_schedules s WHERE s.back_job_id = back_jobs.id AND s.status = 'rejected') THEN 'schedule_rejected'
            WHEN back_jobs.handed_off_at IS NOT NULL THEN 'with_logistics'
            WHEN back_jobs.scope = 'in_scope' OR back_jobs.payment_status IN ('partial', 'fully_paid') THEN 'for_logistics'
            WHEN back_jobs.sales_status = 'won' THEN 'awaiting_payment'
            WHEN back_jobs.sales_status IN ('quoted', 'revision') THEN back_jobs.sales_status
            WHEN back_jobs.scope = 'out_of_scope' THEN 'for_quotation'
            ELSE 'awaiting_scope'
        END
        SQL;
}
