<?php

namespace App\Services;

use App\Data\WrittenFiles;
use App\Enums\BackJobDocumentType;
use App\Enums\BackJobHistoryTrack;
use App\Enums\BackJobProcessStatus;
use App\Enums\BackJobScheduleStatus;
use App\Enums\BackJobScope;
use App\Enums\InquiryStatusTrack;
use App\Enums\NotificationType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\QuotationApprovalStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\BackJob;
use App\Models\BackJobFile;
use App\Models\BackJobPayment;
use App\Models\BackJobSchedule;
use App\Models\BackJobStatusHistory;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Services\Notification\NotificationService;
use App\Support\StoredFileName;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Every step of a back job (release 1: the in-scope route): log, edit,
 * cancel, decide the scope, give to logistics, propose a visit, approve or
 * reject it, and move the process. Each checks who may
 * (BackJobPolicy, InquiryPolicy::createBackJob()) and that the back job's
 * state allows it (BackJobStatusRules), writes the change and its log entry,
 * and tells whoever acts next. The one making the change is never told.
 *
 * Has to run inside a transaction; each step locks the back job's row
 * (findVisibleByReferenceForUpdate()). A back job the user does not read is a
 * 404, as for an inquiry.
 */
class BackJobService
{
    public function __construct(
        public readonly BackJobRepositoryInterface $backJobs,
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly NotificationService $notifications,
        public readonly QuotationApprovalRequests $approvals,
    ) {}

    /**
     * Log a back job on a closed inquiry, with its photos.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function create(User $by, string $inquiryReference, string $title, string $concern, array $photos, WrittenFiles $written): BackJob
    {
        $inquiry = $this->inquiries->findVisibleByReferenceForUpdate($by, $inquiryReference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$inquiryReference]);

        Gate::forUser($by)->authorize('createBackJob', $inquiry);

        if (! $inquiry->isClosed()) {
            throw ValidationException::withMessages(['inquiry' => "{$inquiry->reference} is not closed yet. A back job is for a project logistics has completed."]);
        }

        if ($inquiry->coordinator_id === null) {
            throw ValidationException::withMessages(['inquiry' => "{$inquiry->reference} has no service coordinator yet. Logistics assigns one from the Inquiry list."]);
        }

        $backJob = $this->backJobs->create([
            'reference' => BackJob::REFERENCE_PREFIX.str_pad((string) $this->backJobs->nextReferenceNumber(), 4, '0', STR_PAD_LEFT),
            'inquiry_id' => $inquiry->id,
            'title' => $title,
            'concern' => $concern,
            // The inquiry's coordinator owns it, whoever logs it (the owner may, standing in).
            'coordinator_id' => $inquiry->coordinator_id,
            'created_by' => $by->id,
        ]);
        $backJob->setRelation('inquiry', $inquiry);

        $entry = $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Logged, null, null, $by->id, Date::now());
        $this->storePhotos($backJob, $by, $photos, $entry, $written);

        $this->notify($by, $this->salesHandlers($inquiry), $inquiry, "{$by->name} logged back job {$backJob->reference} on {$inquiry->reference}: {$title}. Decide whether it is in scope.");

        return $backJob;
    }

    /**
     * Change its title and concern, and add photos, until the scope is decided.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function update(User $by, string $reference, string $title, string $concern, array $photos, WrittenFiles $written): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('update', $backJob);
        $this->ensure(BackJobStatusRules::canEdit($backJob), $backJob, 'can no longer be edited: its scope is decided.');

        $backJob->forceFill(['title' => $title, 'concern' => $concern])->save();
        $entry = $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Edited, null, null, $by->id, Date::now());
        $this->storePhotos($backJob, $by, $photos, $entry, $written);

        return $backJob;
    }

    /** Withdraw it, with the reason, before logistics works it and while no money is in. */
    public function cancel(User $by, string $reference, string $reason): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('cancel', $backJob);
        $this->ensure(BackJobStatusRules::canCancel($backJob), $backJob, 'can no longer be cancelled: logistics is working it, or a payment is in.');

        $from = $backJob->status->value;
        $now = Date::now();
        $backJob->forceFill(['cancelled_at' => $now, 'cancelled_by' => $by->id, 'cancel_reason' => $reason])->save();
        // A quotation still waiting for the owner has nothing left to approve.
        $this->approvals->withdrawPending($by, $backJob, 'the back job was cancelled.');
        $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Cancelled, $from, 'cancelled', $by->id, $now, $reason);

        $recipients = $backJob->isHandedOff() ? $this->logisticsFor($backJob) : $this->salesHandlers($backJob->inquiry);
        $this->notify($by, $recipients, $backJob->inquiry, "{$by->name} cancelled back job {$backJob->reference}: {$reason}");

        return $backJob;
    }

    /** The sales handler's call, once and final: in scope (warranty) or out of scope (to be quoted). */
    public function decideScope(User $by, string $reference, BackJobScope $scope, ?string $note): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('decideScope', $backJob);
        $this->ensure(BackJobStatusRules::canDecideScope($backJob), $backJob, 'already has its scope decided.');

        $now = Date::now();
        $backJob->forceFill(['scope' => $scope, 'scope_decided_by' => $by->id, 'scope_decided_at' => $now, 'scope_note' => $note])->save();
        $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Scope, null, $scope->value, $by->id, $now, $note);

        $next = $scope === BackJobScope::InScope ? 'Give it to logistics when ready.' : 'It will be quoted to the client first.';
        $this->notify($by, [$backJob->coordinator], $backJob->inquiry, "{$by->name} marked back job {$backJob->reference} {$scope->label()}. {$next}");

        return $backJob;
    }

    /** Give it to the whole logistics team: in scope, or once paid. */
    public function handOff(User $by, string $reference, ?string $note): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('handOff', $backJob);
        $this->ensure(BackJobStatusRules::canHandOff($backJob), $backJob, 'is not ready for logistics: it has to be in scope, or paid.');

        $now = Date::now();
        $backJob->forceFill(['handed_off_at' => $now, 'handed_off_by' => $by->id])->save();
        $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Assignment, null, 'logistics', $by->id, $now, $note);

        $this->notify($by, $this->logisticsTeam(), $backJob->inquiry, "{$by->name} gave back job {$backJob->reference} ({$backJob->inquiry->reference}) to logistics. Propose a visit.");

        return $backJob;
    }

    /**
     * Logistics proposes a visit. The first to propose one takes the back job
     * (`logistics_id`). A proposal after an approved visit is a reschedule:
     * the approved one stands until this one is approved.
     */
    public function proposeSchedule(User $by, string $reference, CarbonInterface $startsAt, ?CarbonInterface $endsAt, ?string $note): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('proposeSchedule', $backJob);
        $this->ensure(BackJobStatusRules::canProposeSchedule($backJob), $backJob, 'cannot take a visit now: it is not with logistics, or one already waits for the coordinator.');

        if ($startsAt->lessThanOrEqualTo(Date::now())) {
            throw ValidationException::withMessages(['startsAt' => 'The visit has to start in the future.']);
        }

        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages(['endsAt' => 'The visit has to end after it starts.']);
        }

        $now = Date::now();
        $schedule = new BackJobSchedule;
        $schedule->forceFill([
            'back_job_id' => $backJob->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => BackJobScheduleStatus::Proposed,
            'proposed_by' => $by->id,
            'proposed_at' => $now,
            'proposal_note' => $note,
        ])->save();

        if ($backJob->logistics_id === null && $by->hasRole(Role::Logistics->value)) {
            $backJob->forceFill(['logistics_id' => $by->id])->save();
        }

        $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Schedule, null, BackJobScheduleStatus::Proposed->value, $by->id, $now, $note, scheduleId: $schedule->id);
        $backJob->unsetRelation('schedules');

        $when = $startsAt->timezone(config('app.timezone'))->format('M j, Y g:i A');
        $this->notify($by, [$backJob->coordinator], $backJob->inquiry, "{$by->name} proposed a visit for back job {$backJob->reference} on {$when}. Approve or reject it.");

        return $backJob;
    }

    /**
     * The coordinator's decision on the visit waiting: approved (the approved
     * one before it, if any, is superseded) or rejected (with the reason).
     */
    public function decideSchedule(User $by, string $reference, int $scheduleId, bool $approve, ?string $note): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('decideSchedule', $backJob);
        $proposed = $backJob->proposedSchedule();

        if ($proposed === null || $proposed->id !== $scheduleId || ! BackJobStatusRules::isOpen($backJob)) {
            throw ValidationException::withMessages(['schedule' => "That visit for {$backJob->reference} is no longer waiting for a decision."]);
        }

        if (! $approve && ($note === null || trim($note) === '')) {
            throw ValidationException::withMessages(['note' => 'Say why the visit does not work, so logistics can propose another.']);
        }

        $now = Date::now();

        if ($approve) {
            $backJob->approvedSchedule()?->forceFill(['status' => BackJobScheduleStatus::Superseded])->save();
        }

        $status = $approve ? BackJobScheduleStatus::Approved : BackJobScheduleStatus::Rejected;
        $proposed->forceFill(['status' => $status, 'decided_by' => $by->id, 'decided_at' => $now, 'decision_note' => $note])->save();
        $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Schedule, BackJobScheduleStatus::Proposed->value, $status->value, $by->id, $now, $note, scheduleId: $proposed->id);
        $backJob->unsetRelation('schedules');

        $message = $approve
            ? "{$by->name} approved the visit for back job {$backJob->reference}."
            : "{$by->name} rejected the visit for back job {$backJob->reference}: {$note} Propose another.";
        $recipients = array_filter([$proposed->proposedBy, $backJob->logistics]);
        $this->notify($by, $recipients === [] ? $this->logisticsTeam() : $recipients, $backJob->inquiry, $message);

        return $backJob;
    }

    /** Logistics moves the work along once a visit is approved; completed is final. */
    public function moveProcess(User $by, string $reference, BackJobProcessStatus $to, string $note): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('updateStatus', [$backJob, InquiryStatusTrack::Process]);

        if (! BackJobStatusRules::canMove($backJob, InquiryStatusTrack::Process) || ! in_array($to->value, BackJobStatusRules::targetsFor($backJob, InquiryStatusTrack::Process), true)) {
            throw ValidationException::withMessages(['to' => "{$backJob->reference} cannot move to {$to->label()} now."]);
        }

        $now = Date::now();
        $from = $backJob->process_status?->value;
        $backJob->forceFill([
            'process_status' => $to,
            'process_status_changed_at' => $now,
            'completed_at' => $to === BackJobProcessStatus::Completed ? $now : null,
        ])->save();
        $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Process, $from, $to->value, $by->id, $now, $note);

        if ($to === BackJobProcessStatus::Completed || $to === BackJobProcessStatus::Delayed || $to === BackJobProcessStatus::OnHold) {
            $this->notify($by, [$backJob->coordinator], $backJob->inquiry, "{$by->name} moved back job {$backJob->reference} to {$to->label()}: {$note}");
        }

        return $backJob;
    }

    /**
     * Release 2: the out-of-scope route's sales and payment moves.
     *
     * - **Sales** (the inquiry's sales handler): quoted, then revision (again
     *   and again), each with the quotation PDF and its total; won or
     *   rejected (the client declined) are final. Won tells accounting. A
     *   quote waits for the owner's approval (QuotationApprovalRequests) and
     *   is made by approveQuote() once approved; one submitted by whoever may
     *   approve it is approved at once.
     * - **Payment** (accounting, once won): awaiting, with the billing
     *   statement and the contract total; then partial or fully paid, with
     *   the receipts, the invoice, the amount received and how it was paid
     *   (cash, bank transfer or check), which a partial
     *   keeps under the contract total and the full payment brings to it.
     *   Paid (partly or in full), the coordinator may give it to logistics.
     *
     * @param  array<string, list<UploadedFile>>  $files  By document type.
     */
    public function moveTrack(User $by, string $reference, InquiryStatusTrack $track, string $to, string $note, array $files, ?string $amount, WrittenFiles $written, ?int $approverId = null, ?PaymentMethod $method = null): BackJob
    {
        $backJob = $this->find($by, $reference);
        Gate::forUser($by)->authorize('updateStatus', [$backJob, $track]);

        if ($track === InquiryStatusTrack::Process) {
            return $this->moveProcess($by, $reference, BackJobProcessStatus::from($to), $note);
        }

        if ($track === InquiryStatusTrack::Sales
            && in_array($to, [SalesStatus::Quoted->value, SalesStatus::Revision->value, SalesStatus::Won->value], true)
            && $backJob->awaitingQuotationApproval()) {
            throw ValidationException::withMessages(['to' => 'A quotation is waiting for the owner\'s approval: wait for the decision, or withdraw it first.']);
        }

        if (! BackJobStatusRules::canMove($backJob, $track) || ! in_array($to, BackJobStatusRules::targetsFor($backJob, $track), true)) {
            throw ValidationException::withMessages(['to' => "{$backJob->reference} cannot move to ".str_replace('_', ' ', $to).' now.']);
        }

        $this->assertFiles($track, $to, $files);
        $field = BackJobStatusRules::extraField($track, $to);
        $cents = null;

        if ($field !== null) {
            $cents = $amount === null || ! is_numeric($amount) || (float) $amount <= 0
                ? throw ValidationException::withMessages([$field => 'Enter the amount.'])
                : (int) round((float) $amount * 100);
        }

        // The owner approves every quotation before it goes anywhere.
        if ($track === InquiryStatusTrack::Sales && BackJobStatusRules::isQuote($to)) {
            $approves = $by->can(Permission::InquiriesQuotationsApprove->value);
            // The owner sales names; one who may approve approves it at once.
            $approver = $approves ? null : $this->approvals->pickApprover($approverId);
            $approval = $this->approvals->submit($by, $backJob, SalesStatus::from($to), (string) self::money($cents), trim($note), $files[BackJobDocumentType::Quotation->value][0], $this->folder($backJob), $written, $approver);

            if ($approves) {
                $this->approveQuote($backJob, $approval, $by);
            } else {
                $this->approvals->notifySubmitted($by, $backJob, $approval);
            }

            return $backJob;
        }

        // The client declined: a quotation still waiting has nothing left to approve.
        if ($track === InquiryStatusTrack::Sales && $to === SalesStatus::Rejected->value) {
            $this->approvals->withdrawPending($by, $backJob, 'the client declined.');
        }

        $now = Date::now();
        $column = $track->column();
        $from = $backJob->{$column}?->value;
        $changes = [$column => $to, "{$column}_changed_at" => $now];

        if ($track === InquiryStatusTrack::Payment && $to === PaymentStatus::Awaiting->value) {
            $changes['contract_total'] = self::money($cents);
        }

        if ($track === InquiryStatusTrack::Payment && $field === BackJobStatusRules::AMOUNT_RECEIVED) {
            if ($method === null) {
                throw ValidationException::withMessages([BackJobStatusRules::PAYMENT_METHOD => 'Choose how the payment was made.']);
            }

            $contract = (int) round((float) $backJob->contract_total * 100);
            $paid = (int) round((float) $backJob->payments()->sum('amount') * 100) + (int) $cents;

            if ($to === PaymentStatus::Partial->value && $paid >= $contract) {
                throw ValidationException::withMessages([$field => 'That brings the payments to the full contract total: mark it fully paid instead.']);
            }

            if ($to === PaymentStatus::FullyPaid->value && $paid !== $contract) {
                throw ValidationException::withMessages([$field => 'The payments have to add up to the contract total of ₱'.number_format($contract / 100, 2).'; this brings them to ₱'.number_format($paid / 100, 2).'.']);
            }
        }

        $backJob->forceFill($changes)->save();
        $entry = $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::from($track->value), $from, $to, $by->id, $now, $note);

        if ($field === BackJobStatusRules::AMOUNT_RECEIVED) {
            $payment = new BackJobPayment;
            $payment->forceFill(['back_job_id' => $backJob->id, 'amount' => self::money($cents), 'method' => $method, 'recorded_by' => $by->id, 'received_at' => $now, 'created_at' => $now])->save();
        }

        foreach ($files as $type => $uploads) {
            foreach ($uploads as $upload) {
                $this->storeFile($backJob, $by, BackJobDocumentType::from($type), $upload, $entry, $written);
            }
        }

        [$recipients, $message] = match (true) {
            $track === InquiryStatusTrack::Sales && $to === SalesStatus::Won->value => [[$backJob->coordinator, ...$this->team(Role::Accounting)], "The client approved the quotation for back job {$backJob->reference}. Accounting bills it next."],
            $track === InquiryStatusTrack::Sales && $to === SalesStatus::Rejected->value => [[$backJob->coordinator], "The client declined the quotation for back job {$backJob->reference}: {$note}"],
            $track === InquiryStatusTrack::Sales => [[$backJob->coordinator], "{$by->name} moved back job {$backJob->reference} to ".str_replace('_', ' ', $to).'.'],
            $to === PaymentStatus::Awaiting->value => [[$backJob->coordinator], "{$by->name} billed back job {$backJob->reference}."],
            default => [[$backJob->coordinator], "{$by->name} recorded a payment on back job {$backJob->reference}. Give it to logistics when ready."],
        };
        $this->notify($by, $recipients, $backJob->inquiry, $message);

        return $backJob;
    }

    /**
     * Record a payment PayMongo confirmed for the back job: the payment row
     * (online, PayMongo's payment as its reference, no one recording it),
     * and payment moved to partial or fully paid when that changes, logged
     * with no one as the actor. The coordinator is told, as for a payment
     * accounting records. Expects the back job locked, in the transaction
     * the online payment is recorded in.
     *
     * A payment is recorded whatever state the back job is in: the money is
     * in. Payment moves only while won and still collecting.
     */
    public function recordOnlinePayment(BackJob $backJob, int $amountCentavos, string $paymentId, CarbonInterface $paidAt, string $note): BackJobPayment
    {
        $payment = new BackJobPayment;
        $payment->forceFill([
            'back_job_id' => $backJob->id,
            'amount' => self::money($amountCentavos),
            'method' => PaymentMethod::Online,
            'reference' => $paymentId,
            'recorded_by' => null,
            'received_at' => $paidAt,
            'created_at' => Date::now(),
        ])->save();

        if ($backJob->sales_status !== SalesStatus::Won
            || ! in_array($backJob->payment_status, [PaymentStatus::Awaiting, PaymentStatus::Partial], true)
            || $backJob->isCancelled()) {
            return $payment;
        }

        $contract = (int) round((float) $backJob->contract_total * 100);
        $paid = (int) round((float) $backJob->payments()->sum('amount') * 100);
        $target = $paid >= $contract ? PaymentStatus::FullyPaid : PaymentStatus::Partial;

        if ($target !== $backJob->payment_status) {
            $now = Date::now();
            $from = $backJob->payment_status->value;
            $backJob->forceFill(['payment_status' => $target, 'payment_status_changed_at' => $now])->save();
            $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Payment, $from, $target->value, null, $now, $note);
        }

        $to = array_filter([$backJob->coordinator]);

        if ($to !== []) {
            $this->notifications->send($to, NotificationType::Inquiry, $backJob->inquiry_id, "The client paid online on back job {$backJob->reference}. Give it to logistics when ready.");
        }

        return $payment;
    }

    /**
     * Make the quote held on `$approval` now that it is approved: the new
     * revision and its total, the sales move and its log entry (by whoever
     * submitted it), the quotation as that entry's file, and the coordinator
     * told. Expects the back job locked and the approval still pending;
     * refused when the back job has moved on since.
     *
     * @throws ValidationException When the move no longer fits the back job.
     */
    public function approveQuote(BackJob $backJob, QuotationApproval $approval, User $by): BackJobFile
    {
        $now = Date::now();
        $approval->forceFill(['status' => QuotationApprovalStatus::Approved, 'decided_by' => $by->id, 'decided_at' => $now])->save();
        $backJob->unsetRelation('pendingQuotationApproval');
        $to = $approval->to_status->value;

        if (! BackJobStatusRules::canMove($backJob, InquiryStatusTrack::Sales) || ! in_array($to, BackJobStatusRules::targetsFor($backJob, InquiryStatusTrack::Sales), true)) {
            throw ValidationException::withMessages(['approval' => "{$backJob->reference} has moved on since this quotation was submitted: reject it instead."]);
        }

        $actor = $approval->requestedBy ?? $by;
        $from = $backJob->sales_status?->value;
        $backJob->forceFill([
            'sales_status' => $to,
            'sales_status_changed_at' => $now,
            'quoted_total' => $approval->quoted_total,
            'quote_revision' => ($backJob->quote_revision ?? 0) + 1,
        ])->save();
        $entry = $this->backJobs->recordHistory($backJob, BackJobHistoryTrack::Sales, $from, $to, $actor->id, $now, $approval->note);

        $file = $this->backJobs->addFile($backJob, [
            'document_type' => BackJobDocumentType::Quotation,
            'status_history_id' => $entry->id,
            'revision' => $backJob->quote_revision,
            'disk' => $approval->disk,
            'path' => $approval->path,
            'stored_name' => $approval->stored_name,
            'original_name' => $approval->original_name,
            'mime_type' => $approval->mime_type,
            'size_bytes' => $approval->size_bytes,
            'sha256' => $approval->sha256,
            'uploaded_by' => $approval->requested_by,
        ]);
        $approval->forceFill(['back_job_file_id' => $file->id])->save();

        $this->notify($actor, [$backJob->coordinator], $backJob->inquiry, "{$actor->name} quoted back job {$backJob->reference} at ₱".number_format((float) $backJob->quoted_total, 2).'.');

        return $file;
    }

    /** Where a back job's files go on the private disk. */
    private function folder(BackJob $backJob): string
    {
        return "inquiries/{$backJob->inquiry->reference}/back-jobs/{$backJob->reference}";
    }

    /**
     * The files a move takes (BackJobStatusRules::requiredFiles()): each
     * required slot filled, one file unless it takes several, nothing else.
     *
     * @param  array<string, list<UploadedFile>>  $files
     */
    private function assertFiles(InquiryStatusTrack $track, string $to, array $files): void
    {
        $slots = [];

        foreach (BackJobStatusRules::requiredFiles($track, $to) as $group) {
            foreach ($group['slots'] as $slot) {
                $slots[$slot['type']->value] = $slot;
            }
        }

        foreach ($files as $type => $uploads) {
            if (! isset($slots[$type])) {
                throw ValidationException::withMessages(['files' => 'This update takes no '.str_replace('_', ' ', $type).'.']);
            }
        }

        foreach ($slots as $type => $slot) {
            $count = count($files[$type] ?? []);

            if ($slot['required'] && $count === 0) {
                throw ValidationException::withMessages(["files.{$type}" => "Attach the {$slot['label']}."]);
            }

            if (! $slot['multiple'] && $count > 1) {
                throw ValidationException::withMessages(["files.{$type}" => "Attach one {$slot['label']}."]);
            }
        }
    }

    private static function money(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, '.', '');
    }

    private function find(User $by, string $reference): BackJob
    {
        return $this->backJobs->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(BackJob::class, [$reference]);
    }

    /** @throws ValidationException When the state does not allow the step. */
    private function ensure(bool $allowed, BackJob $backJob, string $reason): void
    {
        if (! $allowed) {
            throw ValidationException::withMessages(['backJob' => $backJob->isFinished()
                ? "{$backJob->reference} is {$backJob->status->label()}: nothing more can change."
                : "{$backJob->reference} {$reason}"]);
        }
    }

    /**
     * The concern photos, on the private disk under
     * inquiries/{inquiry}/back-jobs/{back job}/.
     *
     * @param  list<UploadedFile>  $photos
     */
    private function storePhotos(BackJob $backJob, User $by, array $photos, BackJobStatusHistory $entry, WrittenFiles $written): void
    {
        foreach ($photos as $photo) {
            $this->storeFile($backJob, $by, BackJobDocumentType::ConcernPhoto, $photo, $entry, $written);
        }
    }

    /**
     * One file of the back job, on the private disk under
     * inquiries/{inquiry}/back-jobs/{back job}/, recorded with the update it
     * came with. A quotation keeps the revision it is.
     */
    private function storeFile(BackJob $backJob, User $by, BackJobDocumentType $type, UploadedFile $file, BackJobStatusHistory $entry, WrittenFiles $written): void
    {
        $disk = config('inquiry.disk');
        $name = StoredFileName::for($file);
        $path = Storage::disk($disk)->putFileAs($this->folder($backJob), $file, $name);

        if ($path === false) {
            throw new RuntimeException("Could not store {$file->getClientOriginalName()}.");
        }

        $written->record($path);

        $this->backJobs->addFile($backJob, [
            'document_type' => $type,
            'status_history_id' => $entry->id,
            'revision' => $type === BackJobDocumentType::Quotation ? $backJob->quote_revision : null,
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

    /** @return list<User> The inquiry's sales handler, who decides the scope. */
    private function salesHandlers(Inquiry $inquiry): array
    {
        return array_values($inquiry->salesHandlers()->all());
    }

    /** @return list<User> Who in logistics hears about it: whoever took it, else the team. */
    private function logisticsFor(BackJob $backJob): array
    {
        return $backJob->logistics !== null ? [$backJob->logistics] : $this->logisticsTeam();
    }

    /** @return list<User> Every active logistics member. */
    private function logisticsTeam(): array
    {
        return $this->team(Role::Logistics);
    }

    /** @return list<User> Every active member of a team. */
    private function team(Role $role): array
    {
        return array_values(User::query()
            ->role($role->value)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->get()
            ->all());
    }

    /**
     * Tell them, linked to the inquiry (its Back jobs tab), never the one who
     * made the change.
     *
     * @param  iterable<User|null>  $recipients
     */
    private function notify(User $by, iterable $recipients, Inquiry $inquiry, string $body): void
    {
        $to = [];

        foreach ($recipients as $recipient) {
            if ($recipient !== null && $recipient->id !== $by->id) {
                $to[] = $recipient;
            }
        }

        if ($to !== []) {
            $this->notifications->send($to, NotificationType::Inquiry, $inquiry->id, $body);
        }
    }
}
