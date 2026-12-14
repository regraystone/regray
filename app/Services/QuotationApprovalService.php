<?php

namespace App\Services;

use App\Enums\QuotationApprovalStatus;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The owner's decision on a quotation sales submitted, an inquiry's or an
 * out-of-scope back job's (QuotationApprovalRequests):
 *
 * - approved: the quote move it held is made now
 *   (InquiryStatusUpdateService::approveQuote(), BackJobService::approveQuote()),
 *   so only then does the client see it, the thread get its cards and the
 *   client its notification and email;
 * - rejected, with the reason: nothing moves, and sales submits a corrected one;
 * - withdrawn by sales before the owner decides.
 *
 * Has to run inside a transaction; each locks the inquiry's (or the back
 * job's) row, and a decision on one no longer pending is refused.
 */
class QuotationApprovalService
{
    public function __construct(
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly BackJobRepositoryInterface $backJobs,
        public readonly InquiryStatusUpdateService $inquiryQuotes,
        public readonly BackJobService $backJobQuotes,
        public readonly QuotationApprovalRequests $requests,
    ) {}

    public function approveForInquiry(User $by, string $reference, int $approvalId): Inquiry
    {
        $inquiry = $this->inquiry($by, $reference);
        Gate::forUser($by)->authorize('decideQuotation', $inquiry);
        $approval = $this->pending($inquiry, $approvalId);

        $this->inquiryQuotes->approveQuote($inquiry, $approval, $by);
        $this->requests->notifyApproved($by, $inquiry, $approval);

        return $inquiry;
    }

    public function approveForBackJob(User $by, string $reference, int $approvalId): BackJob
    {
        $backJob = $this->backJob($by, $reference);
        Gate::forUser($by)->authorize('decideQuotation', $backJob);
        $approval = $this->pending($backJob, $approvalId);

        $this->backJobQuotes->approveQuote($backJob, $approval, $by);
        $this->requests->notifyApproved($by, $backJob, $approval);

        return $backJob;
    }

    /** @throws ValidationException When there is no reason. */
    public function rejectForInquiry(User $by, string $reference, int $approvalId, ?string $reason): Inquiry
    {
        $inquiry = $this->inquiry($by, $reference);
        Gate::forUser($by)->authorize('decideQuotation', $inquiry);
        $this->reject($by, $inquiry, $this->pending($inquiry, $approvalId), $reason);

        return $inquiry;
    }

    /** @throws ValidationException When there is no reason. */
    public function rejectForBackJob(User $by, string $reference, int $approvalId, ?string $reason): BackJob
    {
        $backJob = $this->backJob($by, $reference);
        Gate::forUser($by)->authorize('decideQuotation', $backJob);
        $this->reject($by, $backJob, $this->pending($backJob, $approvalId), $reason);

        return $backJob;
    }

    public function withdrawForInquiry(User $by, string $reference, int $approvalId): Inquiry
    {
        $inquiry = $this->inquiry($by, $reference);
        Gate::forUser($by)->authorize('withdrawQuotation', $inquiry);
        $this->withdraw($by, $inquiry, $this->pending($inquiry, $approvalId));

        return $inquiry;
    }

    public function withdrawForBackJob(User $by, string $reference, int $approvalId): BackJob
    {
        $backJob = $this->backJob($by, $reference);
        Gate::forUser($by)->authorize('withdrawQuotation', $backJob);
        $this->withdraw($by, $backJob, $this->pending($backJob, $approvalId));

        return $backJob;
    }

    private function reject(User $by, Inquiry|BackJob $subject, QuotationApproval $approval, ?string $reason): void
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Say why, so sales can correct the quotation.']);
        }

        $approval->forceFill(['status' => QuotationApprovalStatus::Rejected, 'decided_by' => $by->id, 'decided_at' => Date::now(), 'decision_note' => $reason])->save();
        $subject->unsetRelation('pendingQuotationApproval');
        $this->requests->notifyRejected($by, $subject, $approval);
    }

    private function withdraw(User $by, Inquiry|BackJob $subject, QuotationApproval $approval): void
    {
        $approval->forceFill(['status' => QuotationApprovalStatus::Withdrawn, 'decided_by' => $by->id, 'decided_at' => Date::now()])->save();
        $subject->unsetRelation('pendingQuotationApproval');
        $this->requests->notifyWithdrawn($by, $subject, $approval);
    }

    /**
     * The quotation `$approvalId` of the inquiry or back job, still waiting
     * for a decision, locked.
     *
     * @throws ValidationException When it is not waiting any more.
     */
    private function pending(Inquiry|BackJob $subject, int $approvalId): QuotationApproval
    {
        $approval = QuotationApproval::query()
            ->where($subject instanceof Inquiry ? 'inquiry_id' : 'back_job_id', $subject->id)
            ->whereKey($approvalId)
            ->where('status', QuotationApprovalStatus::Pending->value)
            ->lockForUpdate()
            ->first();

        return $approval ?? throw ValidationException::withMessages(['approval' => "That quotation for {$subject->reference} is no longer waiting for a decision."]);
    }

    private function inquiry(User $by, string $reference): Inquiry
    {
        return $this->inquiries->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);
    }

    private function backJob(User $by, string $reference): BackJob
    {
        return $this->backJobs->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(BackJob::class, [$reference]);
    }
}
