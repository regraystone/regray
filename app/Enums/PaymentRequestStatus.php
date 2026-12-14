<?php

namespace App\Enums;

enum PaymentRequestStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Waiting for payment',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
        };
    }
}
