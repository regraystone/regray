<?php

namespace App\Services\Payments;

use App\Enums\OnlinePaymentMethod;

/**
 * The convenience fee a client pays on top for a method, in whole centavos.
 *
 * PayMongo takes its rate of the whole charge plus a fixed amount, so the
 * total is grossed up until what is left after PayMongo's cut is the amount
 * itself (PayMongo's own pass-on-fees formula):
 * total = (amount + fixed) / (1 - rate), rounded up to the centavo. A method
 * whose fee is not passed on (config/payments.php) charges the amount alone.
 *
 * resources/js/lib/convenience-fee.ts shows the same figures before paying;
 * this one is what is charged.
 */
final class ConvenienceFee
{
    /** @return array{fee: int, total: int} */
    public static function for(OnlinePaymentMethod $method, int $amountCentavos): array
    {
        /** @var array{rate: float, fixed_centavos: int, pass_on_fee: bool} $config */
        $config = config("payments.methods.{$method->value}");

        if (! $config['pass_on_fee']) {
            return ['fee' => 0, 'total' => $amountCentavos];
        }

        // Rounded to a millionth of a centavo first, so float noise never adds one.
        $total = (int) ceil(round(($amountCentavos + $config['fixed_centavos']) / (1 - $config['rate']), 6));

        return ['fee' => $total - $amountCentavos, 'total' => $total];
    }
}
