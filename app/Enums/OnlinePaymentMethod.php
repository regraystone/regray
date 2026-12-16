<?php

namespace App\Enums;

/**
 * How a client pays online, each one PayMongo's `payment_method_types` value
 * for its hosted checkout. One method per checkout, so the convenience fee
 * shown before paying is the one charged (config/payments.php).
 */
enum OnlinePaymentMethod: string
{
    case Card = 'card';
    case Gcash = 'gcash';
    case Maya = 'paymaya';
    case Qrph = 'qrph';

    public function label(): string
    {
        return match ($this) {
            self::Card => 'Credit or debit card',
            self::Gcash => 'GCash',
            self::Maya => 'Maya',
            self::Qrph => 'QR Ph (any bank or e-wallet app)',
        };
    }

    /** The method as a receipt names it: "GCash", "Visa ending 4242". */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Card => 'Card',
            self::Gcash => 'GCash',
            self::Maya => 'Maya',
            self::Qrph => 'QR Ph',
        };
    }
}
