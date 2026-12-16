<?php

namespace App\Http\Controllers\Payments;

use App\Enums\InquiryStatusTrack;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequestRequest;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Services\Payments\OnlinePaymentRules;
use App\Services\Payments\Payable;
use App\Services\Payments\PaymentRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Accounting's payment requests, from the inquiry's page or an out-of-scope
 * back job's: ask the client to pay an amount online (a card in the
 * inquiry's thread), or withdraw one. An inquiry or back job this user does
 * not read is a 404, as on its list.
 */
class PaymentRequestController extends Controller
{
    public function __construct(
        public readonly PaymentRequestService $requests,
        public readonly BackJobRepositoryInterface $backJobs,
    ) {}

    public function store(StorePaymentRequestRequest $request, string $reference): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $inquiry = Inquiry::query()->visibleTo($user)->where('reference', $reference)->first() ?? abort(404);

        Gate::authorize('requestPayment', $inquiry);

        $paymentRequest = $this->requests->request($user, Payable::ofInquiry($inquiry), $request->amountCentavos(), $request->label(), $request->note());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$reference}: asked the client to pay ".OnlinePaymentRules::peso($paymentRequest->amount_centavos).'.']);

        return back();
    }

    /** A request on a back job: by whoever moves its payment (BackJobPolicy::updateStatus()). */
    public function storeForBackJob(StorePaymentRequestRequest $request, string $reference): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $backJob = $this->backJobs->findVisibleByReference($user, $reference) ?? abort(404);

        Gate::authorize('updateStatus', [$backJob, InquiryStatusTrack::Payment]);

        $paymentRequest = $this->requests->request($user, Payable::ofBackJob($backJob), $request->amountCentavos(), $request->label(), $request->note());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$reference}: asked the client to pay ".OnlinePaymentRules::peso($paymentRequest->amount_centavos).'.']);

        return back();
    }

    public function destroy(Request $request, PaymentRequest $paymentRequest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($paymentRequest->back_job_id !== null) {
            $backJob = BackJob::query()->visibleTo($user)->whereKey($paymentRequest->back_job_id)->first() ?? abort(404);
            Gate::authorize('updateStatus', [$backJob, InquiryStatusTrack::Payment]);
            $reference = $backJob->reference;
        } else {
            $inquiry = Inquiry::query()->visibleTo($user)->whereKey($paymentRequest->inquiry_id)->first() ?? abort(404);
            Gate::authorize('requestPayment', $inquiry);
            $reference = $inquiry->reference;
        }

        $this->requests->cancel($user, $paymentRequest);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$reference}: payment request withdrawn."]);

        return back();
    }
}
