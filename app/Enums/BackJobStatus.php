<?php

namespace App\Enums;

/**
 * The one status a back job is shown at (BackJobStatusCalculator), from its
 * scope, its three tracks and its schedules.
 */
enum BackJobStatus: string
{
    case AwaitingScope = 'awaiting_scope';
    case ForQuotation = 'for_quotation';
    case Quoted = 'quoted';
    case Revision = 'revision';
    case AwaitingPayment = 'awaiting_payment';
    case ForLogistics = 'for_logistics';
    case WithLogistics = 'with_logistics';
    case ScheduleProposed = 'schedule_proposed';
    case ScheduleRejected = 'schedule_rejected';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Delayed = 'delayed';
    case Completed = 'completed';
    /** The client declined the quotation. */
    case Declined = 'declined';
    /** The coordinator withdrew it. */
    case Cancelled = 'cancelled';

    /** The Backlog page's tab it is under. */
    public function group(): BackJobStatusGroup
    {
        return match ($this) {
            self::AwaitingScope, self::ForQuotation, self::Quoted, self::Revision, self::AwaitingPayment, self::ForLogistics => BackJobStatusGroup::Open,
            self::WithLogistics, self::ScheduleProposed, self::ScheduleRejected, self::Scheduled => BackJobStatusGroup::Scheduling,
            self::InProgress, self::OnHold, self::Delayed => BackJobStatusGroup::InProgress,
            self::Completed => BackJobStatusGroup::Completed,
            self::Declined, self::Cancelled => BackJobStatusGroup::Cancelled,
        };
    }

    /** As the Backlog shows it (resources/js/lib/back-job-statuses.ts). */
    public function label(): string
    {
        return match ($this) {
            self::AwaitingScope => 'Awaiting scope',
            self::ForQuotation => 'For quotation',
            self::Quoted => 'Quoted',
            self::Revision => 'Revision',
            self::AwaitingPayment => 'Awaiting payment',
            self::ForLogistics => 'For logistics',
            self::WithLogistics => 'With logistics',
            self::ScheduleProposed => 'Schedule proposed',
            self::ScheduleRejected => 'Schedule rejected',
            self::Scheduled => 'Scheduled',
            self::InProgress => 'In progress',
            self::OnHold => 'On hold',
            self::Delayed => 'Delayed',
            self::Completed => 'Completed',
            self::Declined => 'Declined',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Whether it is over: completed, declined or cancelled. */
    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Declined, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
