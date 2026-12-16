<?php

/*
|--------------------------------------------------------------------------
| Online payments (PayMongo)
|--------------------------------------------------------------------------
|
| Clients pay toward an inquiry through PayMongo's hosted checkout
| (OnlinePaymentService). The keys are in config/services.php `paymongo`.
|
| - `enabled`: the switch. Off, nobody is shown Pay and nothing can start a
|   checkout; accounting's payment requests still post, for when it is on.
| - `pilot_emails`: while set (comma-separated), only these clients may pay
|   online, for a trial with test accounts. Empty, every client may.
| - `methods`: PayMongo's rate for each method as a fraction plus a fixed
|   amount in centavos, and whether its convenience fee is passed on to the
|   client. Every method starts with its fee not passed on: Regray absorbs
|   PayMongo's fee. The BSP rules that a customer pays no fee for a payment
|   to a merchant (Circular No. 1198, and QR Ph's own rules), and DTI bans
|   card surcharges on consumer sales (DAO No. 10, s. 2006). The Terms and
|   the Refund Policy say no fee is added, so turning one on needs legal
|   advice and new wording there first.
| - `qrph_max_centavos`: QR Ph runs on InstaPay, capped per transfer; a total
|   above it does not offer QR Ph.
| - `min_centavos`: the smallest amount a client may pay at once.
| - `checkout_minutes`: how long a checkout stays open before it is expired.
|
*/

$rate = fn (string $key, string $default): float => (float) env($key, $default);

return [
    'enabled' => (bool) env('PAYMENTS_ENABLED', false),

    'pilot_emails' => array_values(array_filter(array_map(
        fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('PAYMENTS_PILOT_EMAILS', '')),
    ))),

    'methods' => [
        'card' => ['rate' => $rate('PAYMENTS_CARD_RATE', '0.035'), 'fixed_centavos' => (int) env('PAYMENTS_CARD_FIXED_CENTAVOS', 1500), 'pass_on_fee' => (bool) env('PAYMENTS_CARD_PASS_ON_FEE', false)],
        'gcash' => ['rate' => $rate('PAYMENTS_GCASH_RATE', '0.025'), 'fixed_centavos' => 0, 'pass_on_fee' => (bool) env('PAYMENTS_GCASH_PASS_ON_FEE', false)],
        'paymaya' => ['rate' => $rate('PAYMENTS_MAYA_RATE', '0.02'), 'fixed_centavos' => 0, 'pass_on_fee' => (bool) env('PAYMENTS_MAYA_PASS_ON_FEE', false)],
        'qrph' => ['rate' => $rate('PAYMENTS_QRPH_RATE', '0.015'), 'fixed_centavos' => 0, 'pass_on_fee' => (bool) env('PAYMENTS_QRPH_PASS_ON_FEE', false)],
    ],

    'qrph_max_centavos' => (int) env('PAYMENTS_QRPH_MAX_CENTAVOS', 5_000_000),

    'min_centavos' => (int) env('PAYMENTS_MIN_CENTAVOS', 10_000),

    'checkout_minutes' => (int) env('PAYMENTS_CHECKOUT_MINUTES', 60),
];
