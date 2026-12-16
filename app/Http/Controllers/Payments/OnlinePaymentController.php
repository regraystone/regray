<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StartOnlinePaymentRequest;
use App\Models\Inquiry;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\OnlinePaymentRules;
use App\Services\Payments\OnlinePaymentService;
use App\Services\Payments\Payable;
use App\Services\Payments\PaymongoException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * A client paying online. Starting sends the browser to PayMongo's hosted
 * checkout; PayMongo sends it back to the return page, which shows the
 * payment as PayMongo reports it (OnlinePaymentService::sync()), never as
 * the URL says. Both are the paying client's alone: anyone else gets a 404.
 */
class OnlinePaymentController extends Controller
{
    public function __construct(
        public readonly OnlinePaymentService $payments,
    ) {}

    public function store(StartOnlinePaymentRequest $request, string $reference): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(OnlinePaymentRules::isEnabledFor($user), 404);

        $inquiry = Inquiry::query()->where('reference', $reference)->where('client_id', $user->id)->first() ?? abort(404);
        $paymentRequest = $request->paymentRequestId() === null ? null
            : (PaymentRequest::query()->whereKey($request->paymentRequestId())->where('inquiry_id', $inquiry->id)->first() ?? abort(404));

        // A back job's request pays toward the back job; anything else, the inquiry.
        $payable = $paymentRequest === null ? Payable::ofInquiry($inquiry) : Payable::forRequest($paymentRequest);

        abort_unless(OnlinePaymentRules::canPayFor($user, $payable), 403, 'This is not open for payment right now.');

        $payment = $this->payments->start($user, $payable, $paymentRequest, $request->amountCentavos(), $request->paymentMethod());

        return Inertia::location((string) $payment->checkout_url);
    }

    public function return(Request $request, OnlinePayment $onlinePayment): Response
    {
        abort_unless($onlinePayment->paid_by !== null && $onlinePayment->paid_by === $request->user()?->id, 404);

        if ($onlinePayment->isPending()) {
            try {
                $onlinePayment = $this->payments->sync($onlinePayment);
            } catch (PaymongoException $exception) {
                // Shown as still confirming; the webhook or the sweep records it.
                report($exception);
            }
        }

        $payable = Payable::forPayment($onlinePayment);
        $inquiry = $payable->inquiry;

        return Inertia::render('payment-return', [
            'payment' => [
                'id' => $onlinePayment->id,
                'status' => $onlinePayment->status->value,
                'method' => $onlinePayment->methodDescription(),
                'amount' => $onlinePayment->amount_centavos,
                'fee' => $onlinePayment->fee_centavos,
                'total' => $onlinePayment->total_centavos,
                'receiptNumber' => $onlinePayment->receipt_number,
                'paidAt' => $onlinePayment->paid_at?->toIso8601String(),
                'cancelled' => $request->boolean('cancelled'),
            ],
            'inquiry' => [
                'reference' => $inquiry->reference,
                'name' => $inquiry->name,
                'url' => route('quote.show', $inquiry->reference),
                // What it paid toward: the inquiry, or one of its back jobs.
                'paidToward' => $payable->reference(),
            ],
        ]);
    }
}
