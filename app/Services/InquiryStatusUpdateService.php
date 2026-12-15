<?php

namespace App\Services;

use App\Data\WrittenFiles;
use App\Enums\DocumentType;
use App\Enums\InquiryStatusTrack;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\ProcessStatus;
use App\Enums\QuotationApprovalStatus;
use App\Enums\SalesStatus;
use App\Events\QuotationSent;
use App\Models\Inquiry;
use App\Models\InquiryFile;
use App\Models\InquiryStatusHistory;
use App\Models\QuotationApproval;
use App\Models\User;
use App\Policies\InquiryFileUploads;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Support\StoredFileName;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Staff move an inquiry's sales, payment or logistics status by hand, from the
 * Inquiry list's Update Status dialog. Whether the user may move the track at
 * all is the caller's (InquiryPolicy::updateStatus); this checks the move
 * itself, under the inquiry's row lock, and writes it:
 *
 * 1. the target is allowed from the current status (InquiryStatusRules);
 * 2. the note is there, at most 500 characters;
 * 3. every file the target needs is there, one where one is asked for;
 * 4. the amount: a quoted total above 0, or an amount received that keeps a
 *    partial payment under the quoted total and brings a full payment to it;
 * 5. the files are stored through the uploader rule (InquiryFileUploads), each
 *    pointing at the update's history row, so they read as one group;
 * 6. the move goes through InquiryStatusService::transition(), with the note,
 *    and so posts the card; a quotation also posts its own card (QuotationSent);
 *    a quote (quoted or revision) is not made here but held for the owner's
 *    approval (QuotationApprovalRequests), and made by approveQuote() once
 *    the owner approves it (QuotationApprovalService); one submitted by
 *    whoever may approve it is approved at once;
 * 7. a close (logistics completing) names the service coordinator, an active
 *    one, who is made the inquiry's coordinator (CoordinatorService).
 *
 * Quoting is a new quotation revision with its total. The job order comes
 * with the win (or later, attachJobOrder()). Logistics starts at
 * order_received once the inquiry has both its job order and a payment in
 * (partial or fully paid), so a project never reaches logistics, or closes,
 * before anyone has paid. A payment is a `payment_transactions` row. A full
 * refund cancels the inquiry: sales moves on its own from for refund to
 * rejected, by the same user.
 *
 * Has to run inside a transaction: the caller removes the written files if it
 * fails (`$written`).
 */
class InquiryStatusUpdateService
{
    /** The note on the sales move a full refund makes. */
    public const REFUNDED_NOTE = 'Cancelled automatically: the refund was settled in full.';

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiryRepository,
        public readonly InquiryStatusService $inquiryStatusService,
        public readonly InquiryFileUploads $fileUploads,
        public readonly CoordinatorService $coordinators,
        public readonly QuotationApprovalRequests $approvals,
    ) {}

    /**
     * @param  array<string, list<UploadedFile>>  $files  By document type.
     *
     * @throws ModelNotFoundException When there is no such inquiry, or `$by` does not read it.
     * @throws ValidationException When the move or what it carries is refused.
     */
    public function update(
        User $by,
        string $reference,
        InquiryStatusTrack $track,
        string $to,
        string $note,
        array $files,
        ?string $amount,
        WrittenFiles $written,
        ?int $coordinatorId = null,
        ?int $approverId = null,
        ?PaymentMethod $method = null,
    ): Inquiry {
        $inquiry = $this->inquiryRepository->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

        $this->assertMove($inquiry, $track, $to);
        $this->assertNote($note);
        $this->assertFiles($track, $to, $files);
        $amount = $this->assertAmount($inquiry, $track, $to, $amount);
        $coordinator = InquiryStatusRules::requiresCoordinator($track, $to) ? $this->coordinators->pick($coordinatorId) : null;

        $target = $track->status($to);

        // The owner approves every quotation before it goes anywhere.
        if ($track === InquiryStatusTrack::Sales && InquiryStatusRules::isQuote($to)) {
            $this->submitQuote($inquiry, $by, SalesStatus::from($to), (string) $amount, trim($note), $files[DocumentType::Quotation->value][0], $written, $approverId);

            return $inquiry;
        }

        // The client declined: a quotation still waiting has nothing left to approve.
        if ($target === SalesStatus::Rejected) {
            $this->approvals->withdrawPending($by, $inquiry, 'the client declined.');
        }

        if ($target === PaymentStatus::Awaiting) {
            $this->inquiryRepository->recordContractTotal($inquiry, (string) $amount);
        }

        if ($target === PaymentStatus::Partial || $target === PaymentStatus::FullyPaid) {
            $this->inquiryRepository->addPayment($inquiry, (string) $amount, $by->id, Date::now(), method: $method ?? throw ValidationException::withMessages([InquiryStatusRules::PAYMENT_METHOD => 'Choose how the payment was made.']));
        }

        if ($target === PaymentStatus::PartiallyRefunded || $target === PaymentStatus::Refunded) {
            $this->inquiryRepository->addRefund($inquiry, (string) $amount, $by->id, Date::now());
        }

        $history = $this->inquiryStatusService->transition($inquiry, $track, $target, $by, trim($note));

        foreach (InquiryStatusRules::requiredFiles($track, $to) as $group) {
            foreach ($group['slots'] as $slot) {
                foreach ($files[$slot['type']->value] ?? [] as $file) {
                    $stored = $this->storeFile($inquiry, $by, $slot['type'], $file, $history, $written);

                    // Its own card in the thread, after the inquiry card the move posts.
                    if ($stored->document_type === DocumentType::Quotation) {
                        event(new QuotationSent($stored));
                    }
                }
            }
        }

        if (($target === PaymentStatus::Partial || $target === PaymentStatus::FullyPaid) && $this->readyForLogistics($inquiry)) {
            $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Process, ProcessStatus::OrderReceived, $by, trim($note));
        }

        if ($coordinator !== null) {
            $this->coordinators->assign($inquiry, $coordinator, $by);
        }

        // Once all of it has gone back, the inquiry is over: sales is rejected,
        // which cancels it, and accounting's badge reads refunded.
        if ($target === PaymentStatus::Refunded) {
            $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Sales, SalesStatus::Rejected, $by, self::REFUNDED_NOTE);
        }

        return $inquiry;
    }

    /**
     * Sales uploads the job order after winning without one, once. When a
     * payment is already in, it starts logistics at order_received and the file
     * is that update's group; otherwise the file stands on its own and the
     * first payment starts logistics.
     *
     * @param  list<UploadedFile>  $files
     *
     * @throws ModelNotFoundException When there is no such inquiry, or `$by` does not read it.
     * @throws ValidationException When the job order cannot be uploaded now, or is not one file.
     */
    public function attachJobOrder(User $by, string $reference, string $note, array $files, WrittenFiles $written): Inquiry
    {
        $inquiry = $this->inquiryRepository->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

        if (! InquiryStatusRules::canUploadJobOrder($inquiry)) {
            throw ValidationException::withMessages(['files.job_order' => $inquiry->sales_status !== SalesStatus::Won
                ? 'The job order comes once the client has approved the quotation.'
                : 'The job order is already in.']);
        }

        $this->assertNote($note);

        if (count($files) !== 1) {
            throw ValidationException::withMessages(['files.job_order' => 'Add one job order.']);
        }

        $history = in_array($inquiry->payment_status, [PaymentStatus::Partial, PaymentStatus::FullyPaid], true)
            ? $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Process, ProcessStatus::OrderReceived, $by, trim($note))
            : null;
        $this->storeFile($inquiry, $by, DocumentType::JobOrder, $files[0], $history, $written);

        return $inquiry;
    }

    /**
     * Make the quote move held on `$approval` now that it is approved: the
     * new revision and its total, the sales move (by whoever submitted it, so
     * the card and the client's email name them), the quotation as the
     * update's file, and its card. Expects the inquiry locked and the approval
     * still pending; refused when the inquiry has moved on since.
     *
     * @throws ValidationException When the move no longer fits the inquiry.
     */
    public function approveQuote(Inquiry $inquiry, QuotationApproval $approval, User $by): InquiryFile
    {
        $approval->forceFill(['status' => QuotationApprovalStatus::Approved, 'decided_by' => $by->id, 'decided_at' => Date::now()])->save();
        $inquiry->unsetRelation('pendingQuotationApproval');

        try {
            $this->assertMove($inquiry, InquiryStatusTrack::Sales, $approval->to_status->value);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['approval' => "{$inquiry->reference} has moved on since this quotation was submitted: reject it instead."]);
        }

        $this->inquiryRepository->recordQuote($inquiry, ($inquiry->quote_revision ?? 0) + 1, $approval->quoted_total);
        $history = $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Sales, $approval->to_status, $approval->requestedBy ?? $by, $approval->note);

        $file = $this->inquiryRepository->addFile($inquiry, [
            'document_type' => DocumentType::Quotation,
            'status_history_id' => $history->id,
            'revision' => $inquiry->quote_revision,
            'disk' => $approval->disk,
            'path' => $approval->path,
            'stored_name' => $approval->stored_name,
            'original_name' => $approval->original_name,
            'mime_type' => $approval->mime_type,
            'size_bytes' => $approval->size_bytes,
            'sha256' => $approval->sha256,
            'uploaded_by' => $approval->requested_by,
        ]);
        $approval->forceFill(['inquiry_file_id' => $file->id])->save();

        // Its own card in the thread, after the inquiry card the move posts.
        event(new QuotationSent($file));

        return $file;
    }

    /**
     * Hold the quote for the owner, or make it at once when the one submitting
     * it may approve it.
     */
    private function submitQuote(Inquiry $inquiry, User $by, SalesStatus $to, string $amount, string $note, UploadedFile $file, WrittenFiles $written, ?int $approverId): void
    {
        $this->fileUploads->authorize($by, DocumentType::Quotation, $inquiry);
        $approves = $by->can(Permission::InquiriesQuotationsApprove->value);
        // The owner sales names (by default, the one on its quotation letter); one who may approve approves it at once.
        $approver = $approves ? null : $this->approvals->pickApprover($approverId, $inquiry->quotationLetterOwnerId());
        $approval = $this->approvals->submit($by, $inquiry, $to, $amount, $note, $file, "inquiries/{$inquiry->reference}", $written, $approver);

        if ($approves) {
            $this->approveQuote($inquiry, $approval, $by);

            return;
        }

        $this->approvals->notifySubmitted($by, $inquiry, $approval);
    }

    /** Whether a payment may start logistics: the job order is in and logistics has not started. */
    /**
     * Move payment for a payment just added to the ledger online, with no
     * one making the move (OnlinePaymentService): to fully paid once the
     * payments reach the total, or from awaiting to partial before that. A
     * second partial payment moves nothing. The first payment on an inquiry
     * with its job order starts logistics at order_received, as a payment
     * accounting records does.
     *
     * Only while billing is open (sales won, payment awaiting or partial):
     * money that arrives after a refund was asked for is in the ledger, and
     * accounting decides what happens to it. Expects the inquiry locked.
     */
    public function applyOnlinePayment(Inquiry $inquiry, string $note): void
    {
        if ($inquiry->sales_status !== SalesStatus::Won
            || ! in_array($inquiry->payment_status, [PaymentStatus::Awaiting, PaymentStatus::Partial], true)) {
            return;
        }

        $total = (int) round((float) ($inquiry->contract_total ?? $inquiry->quoted_total) * 100);
        $target = $this->inquiryRepository->paidCentavos($inquiry) >= $total ? PaymentStatus::FullyPaid : PaymentStatus::Partial;

        if ($target === $inquiry->payment_status) {
            return;
        }

        $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Payment, $target, null, $note);

        if ($this->readyForLogistics($inquiry)) {
            $this->inquiryStatusService->transition($inquiry, InquiryStatusTrack::Process, ProcessStatus::OrderReceived, null, $note);
        }
    }

    private function readyForLogistics(Inquiry $inquiry): bool
    {
        return $inquiry->process_status === null && $inquiry->hasJobOrder();
    }

    private function assertMove(Inquiry $inquiry, InquiryStatusTrack $track, string $to): void
    {
        $current = $inquiry->{$track->column()}?->value;

        if ($to === $current && ! ($track === InquiryStatusTrack::Sales && $to === SalesStatus::Revision->value)) {
            throw ValidationException::withMessages(['to' => 'Choose a status other than the current one.']);
        }

        if ($track === InquiryStatusTrack::Sales
            && in_array($to, [SalesStatus::Quoted->value, SalesStatus::Revision->value, SalesStatus::Won->value], true)
            && $inquiry->awaitingQuotationApproval()) {
            throw ValidationException::withMessages(['to' => 'A quotation is waiting for the owner\'s approval: wait for the decision, or withdraw it first.']);
        }

        if (! InquiryStatusRules::canMove($inquiry, $track) || ! in_array($to, InquiryStatusRules::targetsFor($inquiry, $track), true)) {
            throw ValidationException::withMessages(['to' => $track === InquiryStatusTrack::Payment && ! InquiryStatusRules::isApproved($inquiry)
                ? 'Payment starts once the client has approved the quotation.'
                : 'This inquiry cannot move to that status.']);
        }
    }

    private function assertNote(string $note): void
    {
        $length = mb_strlen(trim($note));

        if ($length === 0) {
            throw ValidationException::withMessages(['note' => 'Add a note explaining this change.']);
        }

        if ($length > InquiryStatusRules::NOTE_MAX_LENGTH) {
            throw ValidationException::withMessages(['note' => 'Keep the note to 500 characters.']);
        }
    }

    /** @param  array<string, list<UploadedFile>>  $files */
    private function assertFiles(InquiryStatusTrack $track, string $to, array $files): void
    {
        $required = [];
        $errors = [];

        foreach (InquiryStatusRules::requiredFiles($track, $to) as $group) {
            foreach ($group['slots'] as $slot) {
                $type = $slot['type']->value;
                $count = count($files[$type] ?? []);
                $required[] = $type;

                if ($count === 0 && $slot['required']) {
                    $errors["files.{$type}"] = "Add the {$slot['label']}.";
                } elseif (! $slot['multiple'] && $count > 1) {
                    $errors["files.{$type}"] = "Add one {$slot['label']} only.";
                }
            }
        }

        foreach (array_keys($files) as $type) {
            if (! in_array($type, $required, true) && $files[$type] !== []) {
                $errors["files.{$type}"] = 'This status does not take that file.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The amount the move carries, checked against the quoted total.
     *
     * @throws ValidationException
     */
    private function assertAmount(Inquiry $inquiry, InquiryStatusTrack $track, string $to, ?string $amount): ?string
    {
        $field = InquiryStatusRules::extraField($track, $to);

        if ($field === null) {
            return null;
        }

        $centavos = $amount === null ? 0 : (int) round((float) $amount * 100);

        if ($centavos <= 0) {
            throw ValidationException::withMessages([$field => match ($field) {
                InquiryStatusRules::QUOTED_TOTAL => 'Enter the quoted total, above 0.',
                InquiryStatusRules::CONTRACT_TOTAL => 'Enter the total contract amount, above 0.',
                InquiryStatusRules::AMOUNT_REFUNDED => 'Enter the amount refunded, above 0.',
                default => 'Enter the amount received, above 0.',
            }]);
        }

        if ($field === InquiryStatusRules::AMOUNT_REFUNDED) {
            // What the client has paid, net of what has already gone back.
            $held = $this->inquiryRepository->paidCentavos($inquiry);
            $peso = fn (int $value): string => '₱'.number_format($value / 100, 2);

            if ($held <= 0) {
                throw ValidationException::withMessages([$field => 'Nothing has been paid, so there is nothing to refund.']);
            }

            if ($to === PaymentStatus::Refunded->value && $centavos !== $held) {
                throw ValidationException::withMessages([$field => "A full refund has to return the {$peso($held)} still held; this would refund {$peso($centavos)}."]);
            }

            if ($to === PaymentStatus::PartiallyRefunded->value && $centavos >= $held) {
                throw ValidationException::withMessages([$field => "A partial refund has to be less than the {$peso($held)} still held; this would refund {$peso($centavos)}."]);
            }
        }

        if ($field === InquiryStatusRules::AMOUNT_RECEIVED) {
            // An inquiry billed before the contract total was asked for is counted against its quote.
            $total = (int) round((float) ($inquiry->contract_total ?? $inquiry->quoted_total) * 100);
            $paid = $this->inquiryRepository->paidCentavos($inquiry) + $centavos;
            $peso = fn (int $value): string => '₱'.number_format($value / 100, 2);

            if ($to === PaymentStatus::FullyPaid->value && $paid !== $total) {
                throw ValidationException::withMessages([$field => "Full payment has to bring the payments to the contract total of {$peso($total)}; this would make {$peso($paid)}."]);
            }

            if ($to === PaymentStatus::Partial->value && $paid >= $total) {
                throw ValidationException::withMessages([$field => "A partial payment has to leave a balance: this would make {$peso($paid)} of {$peso($total)}."]);
            }
        }

        return number_format($centavos / 100, 2, '.', '');
    }

    /**
     * One of the update's files on the private disk under
     * inquiries/{reference}/, recorded as part of the update's group. The
     * stored name is generated; the uploader's own name is kept only as
     * `original_name`.
     */
    private function storeFile(Inquiry $inquiry, User $by, DocumentType $type, UploadedFile $file, ?InquiryStatusHistory $history, WrittenFiles $written): InquiryFile
    {
        $this->fileUploads->authorize($by, $type, $inquiry);

        $disk = config('inquiry.disk');
        $name = StoredFileName::for($file);
        $path = Storage::disk($disk)->putFileAs("inquiries/{$inquiry->reference}", $file, $name);

        if ($path === false) {
            throw new RuntimeException("Could not store {$file->getClientOriginalName()}.");
        }

        $written->record($path);

        return $this->inquiryRepository->addFile($inquiry, [
            'document_type' => $type,
            'status_history_id' => $history?->id,
            'revision' => $type === DocumentType::Quotation ? $inquiry->quote_revision : null,
            'disk' => $disk,
            'path' => $path,
            'stored_name' => $name,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()) ?: null,
            'uploaded_by' => $by->id,
        ]);
    }
}
