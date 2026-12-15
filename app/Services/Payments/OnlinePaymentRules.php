<?php

namespace App\Services\Payments;

use App\Enums\OnlinePaymentMethod;
use App\Models\Inquiry;
use App\Models\User;

/**
 * When an inquiry can be paid online, by whom, and how.
 *
 * - **Payable:** the client approved the quotation (sales `won`) and
 *   accounting has billed it and is still collecting (payment `awaiting` or
 *   `partial`). Not once it is fully paid, nor once a refund was asked for.
 * - **Who pays:** the inquiry's own client account, never staff and never
 *   for a walk-in (who has no account), and only while online payments are
 *   on and, during a pilot, for the clients in it (config/payments.php).
 *   Accounting asks for a payment only from a client who could pay it.
 * - **Owed:** the contract total (or, billed before that was asked for, the
 *   quoted total) less what has been paid, net of refunds.
 * - **Methods:** every one, with its convenience fee (none unless config
 *   passes one on, and none does by default), but QR Ph only while
 *   the total stays under the InstaPay cap.
 */
final class OnlinePaymentRules
{
    public static function isPayable(Inquiry $inquiry): bool
    {
        return Payable::ofInquiry($inquiry)->isPayable();
    }

    /**
     * Whether the inquiry's client can be asked to pay online: it has a client
     * account (a walk-in has none) for whom online payments are on, so a
     * payment request never reaches a client who could not pay it.
     */
    public static function isOpenToClientOf(Inquiry $inquiry): bool
    {
        // Read whole: a page may have loaded the client with only its name.
        $client = $inquiry->client_id === null ? null : User::query()->with('roles')->find($inquiry->client_id);

        return $client !== null && self::isEnabledFor($client);
    }

    /** Whether online payments are on for this user (the switch, and the pilot list while there is one). */
    public static function isEnabledFor(User $user): bool
    {
        if (! config('payments.enabled') || ! $user->isClient()) {
            return false;
        }

        /** @var list<string> $pilot */
        $pilot = config('payments.pilot_emails');

        return $pilot === [] || in_array(strtolower($user->email), $pilot, true);
    }

    /** Whether `$user` may pay toward this inquiry online now. */
    public static function canPay(User $user, Inquiry $inquiry): bool
    {
        return self::canPayFor($user, Payable::ofInquiry($inquiry));
    }

    /**
     * Whether `$user` may pay toward this inquiry, or this back job of it,
     * online now: they are the inquiry's client, it is payable, and online
     * payments are on for them.
     */
    public static function canPayFor(User $user, Payable $payable): bool
    {
        return $payable->inquiry->client_id !== null
            && $payable->inquiry->client_id === $user->id
            && $payable->isPayable()
            && self::isEnabledFor($user);
    }

    /** The amount the inquiry is billed at, in centavos, or null before it has one. */
    public static function totalCentavos(Inquiry $inquiry): ?int
    {
        return Payable::ofInquiry($inquiry)->totalCentavos();
    }

    /**
     * Each method's figures for paying `$amountCentavos`, in the order the
     * dialog lists them.
     *
     * @return list<array{method: string, label: string, fee: int, total: int, available: bool, reason: string|null}>
     */
    public static function methods(int $amountCentavos): array
    {
        return array_map(function (OnlinePaymentMethod $method) use ($amountCentavos): array {
            $figures = ConvenienceFee::for($method, $amountCentavos);
            $overCap = $method === OnlinePaymentMethod::Qrph && $figures['total'] > (int) config('payments.qrph_max_centavos');

            return [
                'method' => $method->value,
                'label' => $method->label(),
                'fee' => $figures['fee'],
                'total' => $figures['total'],
                'available' => ! $overCap,
                'reason' => $overCap ? 'QR Ph takes up to ₱'.number_format((int) config('payments.qrph_max_centavos') / 100).' at a time.' : null,
            ];
        }, OnlinePaymentMethod::cases());
    }

    public static function isAvailable(OnlinePaymentMethod $method, int $amountCentavos): bool
    {
        foreach (self::methods($amountCentavos) as $figures) {
            if ($figures['method'] === $method->value) {
                return $figures['available'];
            }
        }

        return false;
    }

    /** Pesos as the ledger stores them: "1234.50". */
    public static function pesos(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    /** Pesos as people read them: "₱1,234.50". */
    public static function peso(int $centavos): string
    {
        return '₱'.number_format($centavos / 100, 2);
    }
}
