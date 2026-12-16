<?php

namespace App\Enums;

/**
 * How a payment toward an inquiry or a back job was made: one of the three
 * accounting records by hand, or online through PayMongo, whose own record
 * (OnlinePayment) says by which card or e-wallet.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank transfer',
            self::Check => 'Check',
            self::Online => 'Online',
        };
    }

    /**
     * The ways accounting may record a payment by hand.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Cash, self::BankTransfer, self::Check];
    }

    /** @return list<string> */
    public static function manualValues(): array
    {
        return array_map(fn (self $method): string => $method->value, self::manual());
    }
}
