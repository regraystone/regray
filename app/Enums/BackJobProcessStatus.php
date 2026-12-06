<?php

namespace App\Enums;

/**
 * Logistics' status on a back job, once a schedule is approved: shorter than
 * an inquiry's, since a back job is one visit's work. In progress, on hold
 * and delayed move freely; completed is final.
 */
enum BackJobProcessStatus: string
{
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
    case Delayed = 'delayed';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In progress',
            self::OnHold => 'On hold',
            self::Delayed => 'Delayed',
            self::Completed => 'Completed',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
