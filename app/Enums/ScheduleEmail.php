<?php

namespace App\Enums;

/**
 * Which email a client gets about their showroom visit
 * (ScheduleUpdatedNotification): a step they are told of in the bell, or one
 * of the two reminders (`schedules:remind-clients`).
 */
enum ScheduleEmail: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Updated = 'updated';
    case Cancelled = 'cancelled';
    case Served = 'served';
    case Expired = 'expired';
    case Today = 'today';
    case InAnHour = 'in_an_hour';

    /** The column a reminder is stamped in with the arrival it was sent for; null for a step. */
    public function reminderColumn(): ?string
    {
        return match ($this) {
            self::Today => 'client_day_reminded_for',
            self::InAnHour => 'client_hour_reminded_for',
            default => null,
        };
    }
}
