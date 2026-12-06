<?php

namespace App\Enums;

/**
 * The Backlog's Status filter (beside All statuses and Needs my action): what
 * each back job is waiting on.
 */
enum BackJobStatusGroup: string
{
    /** Waiting on scope, a quotation, payment, or the coordinator to hand it off. */
    case Open = 'open';
    /** With logistics, being scheduled or scheduled. */
    case Scheduling = 'scheduling';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    /** Cancelled, or declined by the client. */
    case Cancelled = 'cancelled';

    /**
     * The display statuses under this choice.
     *
     * @return list<BackJobStatus>
     */
    public function statuses(): array
    {
        return array_values(array_filter(
            BackJobStatus::cases(),
            fn (BackJobStatus $status): bool => $status->group() === $this,
        ));
    }

    /** As the Status filter lists it. */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Scheduling => 'Scheduling',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled or declined',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
