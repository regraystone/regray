<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequestRequest;
use App\Models\Inquiry;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\OnlinePaymentRules;
use App\Services\Payments\PaymentRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Accounting's payment requests, from the inquiry's page: ask the client to
 * pay an amount online (a card in the inquiry's thread), or withdraw one.
 * An inquiry this user does not read is a 404, as on the Inquiry list.
 */
class PaymentRequestController extends Controller
{
    public function __construct(
        public readonly PaymentRequestService $requests,
    ) {}

    public function store(StorePaymentRequestRequest $request, string $reference): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $inquiry = Inquiry::query()->visibleTo($user)->where('reference', $reference)->first() ?? abort(404);

        Gate::authorize('requestPayment', $inquiry);

        $paymentRequest = $this->requests->request($user, $reference, $request->amountCentavos(), $request->label(), $request->note());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$reference}: asked the client to pay ".OnlinePaymentRules::peso($paymentRequest->amount_centavos).'.']);

        return back();
    }

    public function destroy(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $inquiry = Inquiry::query()->visibleTo($user)->whereKey($paymentRequest->inquiry_id)->first() ?? abort(404);

        Gate::authorize('requestPayment', $inquiry);

        $this->requests->cancel($user, $paymentRequest);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$inquiry->reference}: payment request withdrawn."]);

        return back();
    }
}
