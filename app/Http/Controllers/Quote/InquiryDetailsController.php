<?php

namespace App\Http\Controllers\Quote;

use App\Actions\Quote\ShowInquiryDetailsAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quote\ShowInquiryDetailsRequest;
use App\Http\Resources\BackJobDetailsResource;
use App\Http\Resources\BackJobRowResource;
use App\Http\Resources\InquiryDetailsResource;
use App\Models\BackJob;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Services\QuotationApprovalRequests;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InquiryDetailsController extends Controller
{
    public function __construct(
        public readonly ShowInquiryDetailsAction $showInquiryDetails,
        public readonly BackJobRepositoryInterface $backJobs,
    ) {}

    /**
     * One inquiry, read only, loaded by its reference: a client's own inquiry
     * on `quote.show`, and any inquiry for staff on `inquiry.show` (the
     * Inquiry list's View). Both land here.
     *
     * Staff who read the Backlog also get its back jobs (`backJobs`, each
     * with its activity log) and whether they may log one (`canLogBackJob`);
     * a client never gets either key.
     *
     * TODO: leave the parameter a plain `{reference}` string and never type-hint
     * `Inquiry` on this method. SubstituteBindings is prioritized ahead of the
     * permission middleware, so a bound model would 404 before authorizing and
     * let a reader who may not open an inquiry tell which references exist. The
     * 404 comes from the scoped lookup (`whereBelongsTo` the user), never from
     * the route.
     *
     * TODO: before this reaches staff, add `resources/js/pages/not-found.tsx` and
     * a 404 handler beside the 403 one in bootstrap/app.php. Today a 404 renders
     * Laravel's plain "Not Found" page instead of the Inertia UI.
     */
    public function show(ShowInquiryDetailsRequest $request): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $result = $this->showInquiryDetails->execute($viewer, $request->validated('reference'));
        $inquiry = $result['inquiry'];
        $props = [
            'inquiry' => InquiryDetailsResource::make($inquiry)->withConversation($result['conversation'])->resolve($request),
        ];

        if (! $viewer->isClient() && $viewer->can(Permission::BacklogView->value)) {
            $inquiry->loadMissing(['clientRecord:id,full_name', 'client:id,name']);
            $props['backJobs'] = array_values($this->backJobs->forInquiry($inquiry, $viewer)
                ->each(fn (BackJob $backJob) => $backJob->setRelation('inquiry', $inquiry))
                ->map(fn (BackJob $backJob): array => [
                    ...(new BackJobRowResource($backJob))->resolve($request),
                    'history' => BackJobDetailsResource::history($backJob),
                    ...BackJobDetailsResource::money($backJob),
                ])
                ->all());
            // Whom sales asks to approve a back job's quotation; null when the dialog asks no one.
            $props['quotationApprovers'] = QuotationApprovalRequests::approverOptions($viewer);
            $props['canLogBackJob'] = $inquiry->isClosed() && $inquiry->coordinator_id !== null && Gate::forUser($viewer)->allows('createBackJob', $inquiry);
        }

        return Inertia::render('inquiry-details', $props);
    }
}
