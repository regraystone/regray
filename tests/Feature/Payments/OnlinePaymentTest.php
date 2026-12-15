<?php

use App\Enums\MessageType;
use App\Enums\OnlinePaymentMethod;
use App\Enums\OnlinePaymentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Services\Payments\ConvenienceFee;
use App\Services\Payments\OnlinePaymentService;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
 * A client paying online: the checkout charges only what the server works
 * out (amount plus the method's convenience fee), and a payment is recorded
 * only once PayMongo itself reports it paid, once, whichever of the return
 * page, the webhook or the sweep gets there first. Recording it adds the
 * ledger row, moves payment on its own, posts the receipt card and tells
 * the client and the staff.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    enableOnlinePayments();
    fakePaymongo();
});

/** An open request on the inquiry, made as accounting makes one. */
function openPaymentRequest(Inquiry $inquiry, int $centavos = 1_000_000, string $label = 'Down payment'): PaymentRequest
{
    return PaymentRequest::query()->create(['inquiry_id' => $inquiry->id, 'amount_centavos' => $centavos, 'label' => $label, 'status' => PaymentRequestStatus::Open]);
}

/** The client pays through a checkout PayMongo then reports paid, and comes back to the return page. */
function payOnline(User $client, Inquiry $inquiry, array $input, string $source = 'gcash'): OnlinePayment
{
    startOnlinePayment($client, $inquiry, $input)->assertRedirect();
    $payment = OnlinePayment::query()->latest('id')->firstOrFail();
    paymongoPays($payment, source: $source);
    test()->actingAs($client)->get(route('payments.return', $payment))->assertOk();

    return $payment->refresh();
}

it('charges no convenience fee on any method by default (BSP: the customer pays no fee to pay a merchant)', function (OnlinePaymentMethod $method): void {
    expect(ConvenienceFee::for($method, 1_000_000))->toBe(['fee' => 0, 'total' => 1_000_000]);
})->with(OnlinePaymentMethod::cases());

it('works out the convenience fee, once passed on, so what is left after PayMongo\'s cut is the amount', function (OnlinePaymentMethod $method, int $amount, int $fee): void {
    config(["payments.methods.{$method->value}.pass_on_fee" => true]);

    expect(ConvenienceFee::for($method, $amount))->toBe(['fee' => $fee, 'total' => $amount + $fee]);
})->with([
    // 1,000,000 / 0.975 = 1,025,641.03…, up to the centavo.
    'GCash at 2.5%' => [OnlinePaymentMethod::Gcash, 1_000_000, 25_642],
    'Maya at 2%' => [OnlinePaymentMethod::Maya, 1_000_000, 20_409],
    'QR Ph at 1.5%' => [OnlinePaymentMethod::Qrph, 1_000_000, 15_229],
]);

it('passes a card\'s fixed amount on too once its fee is', function (): void {
    config(['payments.methods.card.pass_on_fee' => true]);

    // (1,000,000 + 1,500) / 0.965 = 1,037,823.83…
    expect(ConvenienceFee::for(OnlinePaymentMethod::Card, 1_000_000))->toBe(['fee' => 37_824, 'total' => 1_037_824]);
});

it('opens a PayMongo checkout for a request that charges the amount and the fee, and nothing the browser says', function (): void {
    config(['payments.methods.gcash.pass_on_fee' => true]);
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $request = openPaymentRequest($inquiry);

    startOnlinePayment($client, $inquiry, ['method' => 'gcash', 'paymentRequestId' => $request->id, 'amount' => '1.00'])
        ->assertRedirect('https://checkout.paymongo.com/cs_test_1');

    $payment = OnlinePayment::query()->sole();

    expect($payment->status)->toBe(OnlinePaymentStatus::Pending)
        ->and($payment->amount_centavos)->toBe(1_000_000)
        ->and($payment->fee_centavos)->toBe(25_642)
        ->and($payment->checkout_session_id)->toBe('cs_test_1')
        ->and($payment->payment_intent_id)->toBe('pi_test_1');

    Http::assertSent(function (HttpClientRequest $sent) use ($payment, $inquiry): bool {
        $attributes = $sent->data()['data']['attributes'] ?? [];

        return str_ends_with($sent->url(), '/v1/checkout_sessions')
            && $sent->hasHeader('Idempotency-Key', $payment->idempotency_key)
            && $attributes['payment_method_types'] === ['gcash']
            && array_column($attributes['line_items'], 'amount') === [1_000_000, 25_642]
            && $attributes['send_email_receipt'] === false
            && $attributes['metadata'] === ['online_payment_id' => (string) $payment->id, 'inquiry_reference' => $inquiry->reference];
    });
});

it('lets the client pay part of the balance, and no more than the balance', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client, total: '20000.00');

    startOnlinePayment($client, $inquiry, ['method' => 'card', 'amount' => '20000.01'])
        ->assertSessionHasErrors(['amount' => 'Pay at most the balance of ₱20,000.00.']);

    startOnlinePayment($client, $inquiry, ['method' => 'card', 'amount' => '5000'])
        ->assertRedirect('https://checkout.paymongo.com/cs_test_1');

    expect(OnlinePayment::query()->sole())->payment_request_id->toBeNull()->amount_centavos->toBe(500_000)->fee_centavos->toBe(0);
});

it('does not offer QR Ph above its cap', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);

    startOnlinePayment($client, $inquiry, ['method' => 'qrph', 'amount' => '60000'])
        ->assertSessionHasErrors(['method' => 'Choose another way to pay for this amount.']);

    expect(OnlinePayment::query()->exists())->toBeFalse();
});

it('keeps paying online to the inquiry\'s own client while it is on', function (string $case): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $payer = $client;

    match ($case) {
        'another client' => $payer = inquiryClient(),
        'switched off' => config(['payments.enabled' => false]),
        'outside the pilot' => config(['payments.pilot_emails' => ['someone-else@example.com']]),
        default => null,
    };

    startOnlinePayment($payer, $inquiry, ['method' => 'gcash', 'amount' => '1000'])->assertNotFound();

    expect(OnlinePayment::query()->exists())->toBeFalse();
})->with(['another client', 'switched off', 'outside the pilot']);

it('expires the earlier checkout when the client starts another for the same request', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $request = openPaymentRequest($inquiry);

    startOnlinePayment($client, $inquiry, ['method' => 'gcash', 'paymentRequestId' => $request->id]);
    startOnlinePayment($client, $inquiry, ['method' => 'paymaya', 'paymentRequestId' => $request->id])
        ->assertRedirect('https://checkout.paymongo.com/cs_test_2');

    expect(OnlinePayment::query()->orderBy('id')->pluck('status')->all())->toBe([OnlinePaymentStatus::Expired, OnlinePaymentStatus::Pending]);

    Http::assertSent(fn (HttpClientRequest $sent): bool => str_ends_with($sent->url(), '/v1/checkout_sessions/cs_test_1/expire'));
});

it('tells the client to try again when PayMongo cannot open the checkout', function (): void {
    paymongoIsDown();
    $client = inquiryClient();
    $inquiry = payableInquiry($client);

    startOnlinePayment($client, $inquiry, ['method' => 'gcash', 'amount' => '1000'])
        ->assertSessionHasErrors(['method' => 'We could not open the payment page. Please try again in a moment.']);

    expect(OnlinePayment::query()->sole())->status->toBe(OnlinePaymentStatus::Failed);
});

it('records a payment PayMongo reports paid: ledger, receipt, request, status, receipt card and notices', function (): void {
    Notification::fake();
    $client = inquiryClient();
    $thread = supportThreadFor($client);
    $inquiry = payableInquiry($client, total: '100000.00', jobOrder: false);
    $accounting = User::factory()->role(Role::Accounting)->create();
    assignInquiry($inquiry, $accounting);
    $request = openPaymentRequest($inquiry, 4_000_000, '40% down payment');

    $payment = payOnline($client, $inquiry, ['method' => 'gcash', 'paymentRequestId' => $request->id]);
    $ledger = PaymentTransaction::query()->sole();

    expect($payment->status)->toBe(OnlinePaymentStatus::Paid)
        ->and($payment->receipt_number)->toMatch('/^AR-\d{6}$/')
        ->and($payment->payment_id)->toBe("pay_test_{$payment->id}")
        ->and($payment->payment_transaction_id)->toBe($ledger->id)
        ->and($ledger->amount)->toBe('40000.00')
        ->and($ledger->reference)->toBe("pay_test_{$payment->id}")
        ->and($ledger->recorded_by)->toBeNull()
        ->and($ledger->method)->toBe(PaymentMethod::Online)
        ->and($request->refresh()->status)->toBe(PaymentRequestStatus::Paid)
        ->and($inquiry->refresh()->payment_status)->toBe(PaymentStatus::Partial)
        // No job order yet, so logistics waits for it.
        ->and($inquiry->process_status)->toBeNull()
        ->and(Message::query()->where('conversation_id', $thread->id)->where('type', MessageType::PaymentReceiptCard->value)->value('online_payment_id'))->toBe($payment->id);

    Notification::assertSentTo($client, PaymentReceivedNotification::class);
    expect(UserNotification::query()->where('user_id', $accounting->id)->where('body', 'like', '%paid ₱40,000.00 online (GCash)%')->exists())->toBeTrue();
});

it('moves payment to fully paid once the payments reach the total, and starts logistics', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client, PaymentStatus::Partial, '100000.00');
    $inquiry->paymentTransactions()->create(['kind' => 'payment', 'amount' => '60000.00', 'received_at' => now(), 'created_at' => now()]);

    payOnline($client, $inquiry, ['method' => 'card', 'amount' => '40000'], source: 'card');

    expect($inquiry->refresh()->payment_status)->toBe(PaymentStatus::FullyPaid)
        ->and($inquiry->process_status)->toBe(ProcessStatus::OrderReceived)
        ->and(OnlinePayment::query()->sole())->card_brand->toBe('visa')->card_last4->toBe('4242');
});

it('keeps a second partial payment partial', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client, total: '100000.00');

    payOnline($client, $inquiry, ['method' => 'gcash', 'amount' => '10000']);
    payOnline($client, $inquiry, ['method' => 'gcash', 'amount' => '10000']);

    // Each receipt numbered in turn.
    [$first, $second] = OnlinePayment::query()->orderBy('id')->pluck('receipt_number')->map(fn (string $number): int => (int) substr($number, 3))->all();

    expect($inquiry->refresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and(PaymentTransaction::query()->sum('amount'))->toEqual('20000.00')
        ->and($second)->toBe($first + 1);
});

it('records a payment once however many times it is confirmed', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $payment = payOnline($client, $inquiry, ['method' => 'gcash', 'amount' => '1000']);

    app(OnlinePaymentService::class)->sync($payment);
    $this->actingAs($client)->get(route('payments.return', $payment))->assertOk();

    expect(PaymentTransaction::query()->count())->toBe(1)
        ->and(Message::query()->where('type', MessageType::PaymentReceiptCard->value)->count())->toBeLessThanOrEqual(1);
});

it('does not record a paid amount the checkout did not ask for', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    startOnlinePayment($client, $inquiry, ['method' => 'gcash', 'amount' => '1000']);
    $payment = OnlinePayment::query()->sole();

    paymongoPays($payment, amount: 100);
    app(OnlinePaymentService::class)->sync($payment);

    expect($payment->refresh()->status)->toBe(OnlinePaymentStatus::Pending)
        ->and(PaymentTransaction::query()->exists())->toBeFalse();
});

it('cancels the open requests a payment toward the balance overtook', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client, total: '100000.00');
    $small = openPaymentRequest($inquiry, 1_000_000);
    $large = openPaymentRequest($inquiry, 5_000_000);

    payOnline($client, $inquiry, ['method' => 'gcash', 'amount' => '60000']);

    expect($small->refresh()->status)->toBe(PaymentRequestStatus::Open)
        ->and($large->refresh()->status)->toBe(PaymentRequestStatus::Cancelled)
        ->and($large->cancel_reason)->toBe('The balance is now less than this request.');
});

it('shows the return page only to the client who paid', function (): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $payment = payOnline($client, $inquiry, ['method' => 'gcash', 'amount' => '1000']);

    $this->actingAs($client)->get(route('payments.return', $payment))
        ->assertInertia(fn ($page) => $page->component('payment-return')
            ->where('payment.status', 'paid')
            ->where('payment.receiptNumber', $payment->receipt_number));

    $this->actingAs(inquiryClient())->get(route('payments.return', $payment))->assertNotFound();
});

it('sweeps up a payment whose webhook never came, and expires a checkout past its time', function (): void {
    $client = inquiryClient();
    $paid = payableInquiry($client);
    $stale = payableInquiry($client);

    startOnlinePayment($client, $paid, ['method' => 'gcash', 'amount' => '1000']);
    startOnlinePayment($client, $stale, ['method' => 'gcash', 'amount' => '1000']);
    [$paying, $abandoned] = OnlinePayment::query()->orderBy('id')->get()->all();
    paymongoPays($paying);

    $this->travel(2)->hours();
    $this->artisan('payments:sync')->assertSuccessful();

    expect($paying->refresh()->status)->toBe(OnlinePaymentStatus::Paid)
        ->and($abandoned->refresh()->status)->toBe(OnlinePaymentStatus::Expired);

    Http::assertSent(fn (HttpClientRequest $sent): bool => str_ends_with($sent->url(), '/v1/checkout_sessions/cs_test_2/expire'));
});
