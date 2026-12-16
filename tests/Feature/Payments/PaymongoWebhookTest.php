<?php

use App\Enums\OnlinePaymentStatus;
use App\Models\Inquiry;
use App\Models\OnlinePayment;
use App\Models\PaymentTransaction;
use App\Models\PaymongoWebhookEvent;
use Illuminate\Testing\TestResponse;

/*
 * PayMongo's webhook: let in only with PayMongo's signature over the raw
 * body (the live one with live keys, the test one with test keys), stored
 * once per event, and acted on only by asking PayMongo for the checkout it
 * names, so an event can never record a payment PayMongo does not report.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    enableOnlinePayments();
    fakePaymongo();
});

/** A checkout_session.payment.paid event naming the payment's checkout. */
function checkoutPaidEvent(OnlinePayment $payment, string $eventId = 'evt_test_1', bool $livemode = false, string $type = 'checkout_session.payment.paid'): array
{
    return ['data' => ['id' => $eventId, 'type' => 'event', 'attributes' => [
        'type' => $type,
        'livemode' => $livemode,
        'data' => ['id' => $payment->checkout_session_id, 'type' => 'checkout_session', 'attributes' => ['payment_intent' => ['id' => $payment->payment_intent_id]]],
    ]]];
}

/** Deliver a webhook as PayMongo signs it: `t=…,te=…,li=…` over "t.body", or with the header given. */
function deliverPaymongoEvent(array $payload, ?string $header = null, string $field = 'te', ?string $body = null): TestResponse
{
    $body ??= json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp = (string) time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$body}", 'whsk_test_regray');
    $header ??= "t={$timestamp},te=".($field === 'te' ? $signature : '').',li='.($field === 'li' ? $signature : '');

    return test()->call('POST', route('webhooks.paymongo'), [], [], [], ['HTTP_PAYMONGO_SIGNATURE' => $header, 'CONTENT_TYPE' => 'application/json'], $body);
}

/** A checkout the client has open on a payable inquiry. */
function openCheckout(): OnlinePayment
{
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    startOnlinePayment($client, $inquiry, ['method' => 'gcash', 'amount' => '1000'])->assertRedirect();
    auth()->logout();

    return OnlinePayment::query()->sole();
}

it('records the payment a signed event names once PayMongo reports it paid', function (): void {
    $payment = openCheckout();
    paymongoPays($payment);

    deliverPaymongoEvent(checkoutPaidEvent($payment))->assertOk()->assertJson(['received' => true]);

    expect($payment->refresh()->status)->toBe(OnlinePaymentStatus::Paid)
        ->and(PaymongoWebhookEvent::query()->sole()->processed_at)->not->toBeNull();
});

it('records the payment a payment event names, by its payment intent', function (): void {
    $payment = openCheckout();
    paymongoPays($payment);
    $event = checkoutPaidEvent($payment, type: 'payment.paid');
    $event['data']['attributes']['data'] = ['id' => 'pay_test_x', 'type' => 'payment', 'attributes' => ['payment_intent_id' => $payment->payment_intent_id]];

    deliverPaymongoEvent($event)->assertOk();

    expect($payment->refresh()->status)->toBe(OnlinePaymentStatus::Paid);
});

it('checks the live signature with live keys', function (): void {
    config(['services.paymongo.secret_key' => 'sk_live_regray']);
    $payment = openCheckout();
    paymongoPays($payment);

    deliverPaymongoEvent(checkoutPaidEvent($payment), field: 'te')->assertForbidden();
    deliverPaymongoEvent(checkoutPaidEvent($payment, livemode: true), field: 'li')->assertOk();

    expect($payment->refresh()->status)->toBe(OnlinePaymentStatus::Paid);
});

it('refuses an event without PayMongo\'s signature', function (string $header): void {
    $payment = openCheckout();
    paymongoPays($payment);

    deliverPaymongoEvent(checkoutPaidEvent($payment), header: $header)->assertForbidden();

    expect(PaymongoWebhookEvent::query()->exists())->toBeFalse()
        ->and($payment->refresh()->status)->toBe(OnlinePaymentStatus::Pending);
})->with([
    'no header' => [''],
    'a wrong signature' => ['t=1700000000,te='.str_repeat('a', 64).',li='],
    'only the live signature, with test keys' => ['t=1700000000,te=,li='.str_repeat('b', 64)],
    'no timestamp' => ['te='.str_repeat('c', 64)],
]);

it('refuses a body changed after it was signed', function (): void {
    $payment = openCheckout();
    $body = json_encode(checkoutPaidEvent($payment), JSON_THROW_ON_ERROR);
    $timestamp = (string) time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$body}", 'whsk_test_regray');

    deliverPaymongoEvent([], header: "t={$timestamp},te={$signature},li=", body: str_replace('evt_test_1', 'evt_test_2', $body))->assertForbidden();
});

it('has no webhook while no secret is set', function (): void {
    config(['services.paymongo.webhook_secret' => null]);

    deliverPaymongoEvent(['data' => []])->assertNotFound();
});

it('stores an event delivered twice once', function (): void {
    $payment = openCheckout();
    paymongoPays($payment);

    deliverPaymongoEvent(checkoutPaidEvent($payment))->assertOk();
    deliverPaymongoEvent(checkoutPaidEvent($payment))->assertOk();

    expect(PaymongoWebhookEvent::query()->count())->toBe(1)
        ->and(PaymentTransaction::query()->count())->toBe(1);
});

it('drops events it does not act on, and the other mode\'s', function (array $change): void {
    $payment = openCheckout();
    paymongoPays($payment);
    $event = checkoutPaidEvent($payment);
    $event['data']['attributes'] = [...$event['data']['attributes'], ...$change];

    deliverPaymongoEvent($event)->assertOk();

    expect(PaymongoWebhookEvent::query()->exists())->toBeFalse()
        ->and($payment->refresh()->status)->toBe(OnlinePaymentStatus::Pending);
})->with([
    'another type' => [['type' => 'source.chargeable']],
    'a live event with test keys' => [['livemode' => true]],
]);

it('records nothing for a signed event PayMongo does not back up', function (): void {
    $payment = openCheckout();

    deliverPaymongoEvent(checkoutPaidEvent($payment))->assertOk();

    expect($payment->refresh()->status)->toBe(OnlinePaymentStatus::Pending)
        ->and(PaymentTransaction::query()->exists())->toBeFalse()
        ->and(PaymongoWebhookEvent::query()->sole()->processed_at)->not->toBeNull();
});

it('keeps no session for the webhook', function (): void {
    $payment = openCheckout();

    deliverPaymongoEvent(checkoutPaidEvent($payment))->assertOk()->assertCookieMissing(config('session.cookie'));
});
