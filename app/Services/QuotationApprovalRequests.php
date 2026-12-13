<?php

namespace App\Services;

use App\Data\WrittenFiles;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\QuotationApprovalStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use App\Models\User;
use App\Notifications\QuotationAwaitingApprovalNotification;
use App\Notifications\QuotationRejectedNotification;
use App\Services\Notification\NotificationService;
use App\Support\StoredFileName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Submitting a quotation for the owner's approval, an inquiry's
 * (InquiryStatusUpdateService) or an out-of-scope back job's (BackJobService),
 * and telling people about it and about the owner's decision
 * (QuotationApprovalService).
 *
 * The quote move itself is not made here: it waits on the row until the owner
 * approves it, so the status, the thread cards and the client's notifications
 * all wait too.
 *
 * Sales names the owner who approves it (pickApprover()); that owner alone is
 * asked, in the bell and by email. With no owner in the studio, the admin is
 * asked instead.
 */
class QuotationApprovalRequests
{
    public function __construct(
        public readonly NotificationService $notifications,
    ) {}

    /** The field the Update Status dialog sends the chosen owner in. */
    public const APPROVER = 'approverId';

    /**
     * The owners sales may ask to approve a quotation: active, not archived.
     *
     * @return Builder<User>
     */
    public static function owners(): Builder
    {
        return User::query()
            ->role(Role::Owner->value)
            ->where('is_active', true)
            ->whereNull('archived_at');
    }

    /**
     * The owners for the Update Status dialog, or null when it asks for none:
     * the reader quotes nothing, approves their own quotations, or the studio
     * has no owner (the admin decides).
     *
     * @return list<array{id: int, name: string}>|null
     */
    public static function approverOptions(User $reader): ?array
    {
        $quotes = $reader->can(Permission::InquiriesStatusSales->value) || $reader->can(Permission::BacklogStatusSales->value);

        if (! $quotes || $reader->can(Permission::InquiriesQuotationsApprove->value)) {
            return null;
        }

        $owners = self::owners()->orderBy('name')->get(['users.id', 'name']);

        return $owners->isEmpty() ? null : array_values($owners->map(fn (User $owner): array => ['id' => $owner->id, 'name' => $owner->name])->all());
    }

    /**
     * The owner `$id` names, who will approve the quotation. When it names
     * none: `$default` (the owner on the inquiry's quotation letter, who signs
     * it) while still an owner, else the studio's one owner; required once
     * there are several. Null when the studio has no owner.
     *
     * @throws ValidationException When it names no active owner, or none of several.
     */
    public function pickApprover(?int $id, ?int $default = null): ?User
    {
        if ($id !== null) {
            return self::owners()->whereKey($id)->first()
                ?? throw ValidationException::withMessages([self::APPROVER => 'Choose one of the studio\'s owners.']);
        }

        $letterOwner = $default === null ? null : self::owners()->whereKey($default)->first();

        if ($letterOwner !== null) {
            return $letterOwner;
        }

        $owners = self::owners()->limit(2)->get();

        if ($owners->count() > 1) {
            throw ValidationException::withMessages([self::APPROVER => 'Choose the owner who approves this quotation.']);
        }

        return $owners->first();
    }

    /**
     * Put the quotation on the private disk under `$folder` and hold the move
     * for `$approver`. The file is recorded in `$written`, so a failed
     * transaction takes it away again.
     */
    public function submit(User $by, Inquiry|BackJob $subject, SalesStatus $to, string $quotedTotal, string $note, UploadedFile $file, string $folder, WrittenFiles $written, ?User $approver = null): QuotationApproval
    {
        $disk = config('inquiry.disk');
        $name = StoredFileName::for($file);
        $path = Storage::disk($disk)->putFileAs($folder, $file, $name);

        if ($path === false) {
            throw new RuntimeException("Could not store {$file->getClientOriginalName()}.");
        }

        $written->record($path);

        $approval = new QuotationApproval;
        $approval->forceFill([
            'inquiry_id' => $subject instanceof Inquiry ? $subject->id : null,
            'back_job_id' => $subject instanceof BackJob ? $subject->id : null,
            'to_status' => $to,
            'quoted_total' => $quotedTotal,
            'note' => $note,
            'status' => QuotationApprovalStatus::Pending,
            'requested_by' => $by->id,
            'requested_at' => Date::now(),
            'approver_id' => $approver?->id,
            'disk' => $disk,
            'path' => $path,
            'stored_name' => $name,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()) ?: null,
        ])->save();

        $subject->unsetRelation('pendingQuotationApproval');

        return $approval;
    }

    /** Ask the owner sales named (else the admin) to decide: in the bell, and by email. */
    public function notifySubmitted(User $by, Inquiry|BackJob $subject, QuotationApproval $approval): void
    {
        $revision = ($subject->quote_revision ?? 0) + 1;
        $total = '₱'.number_format((float) $approval->quoted_total, 2);
        $recipients = $this->asked($approval);

        $this->send($by, $recipients, $subject, "{$by->name} submitted a quotation for {$this->name($subject)} (revision {$revision}, {$total}). Approve or reject it.");

        foreach ($recipients as $recipient) {
            if ($recipient->id !== $by->id && $recipient->email_verified_at !== null) {
                $recipient->notify(new QuotationAwaitingApprovalNotification($subject, $approval, $by->name, $revision));
            }
        }
    }

    /**
     * Tell whoever submitted it, the inquiry's other sales handlers, and the
     * owner it asked when someone else (the admin) decided for them, that it
     * is approved.
     */
    public function notifyApproved(User $by, Inquiry|BackJob $subject, QuotationApproval $approval): void
    {
        $sent = $subject instanceof Inquiry ? ' It has gone to the client.' : '';
        $requester = $approval->requestedBy;
        $others = array_values(array_filter(
            [...$this->salesOf($subject), $approval->approver_id === null ? null : $approval->approver()->first()],
            fn (?User $user): bool => $user !== null && $user->id !== $requester?->id,
        ));

        $this->send($by, [$requester], $subject, "{$by->name} approved your quotation for {$this->name($subject)}.{$sent}");
        $this->send($by, $this->unique($others), $subject, "{$by->name} approved the quotation for {$this->name($subject)}.{$sent}");
    }

    /** Tell whoever submitted it and the inquiry's sales handlers, in the bell and by email, why it was rejected. */
    public function notifyRejected(User $by, Inquiry|BackJob $subject, QuotationApproval $approval): void
    {
        $recipients = $this->unique([$approval->requestedBy, ...$this->salesOf($subject)]);

        $this->send($by, $recipients, $subject, "{$by->name} rejected the quotation for {$this->name($subject)}: {$approval->decision_note} Submit a corrected one.");

        foreach ($recipients as $recipient) {
            if ($recipient->id !== $by->id && $recipient->email_verified_at !== null) {
                $recipient->notify(new QuotationRejectedNotification($subject, $approval, $by->name));
            }
        }
    }

    /** @return list<User> The sales handlers of the inquiry (a back job's, its inquiry's). */
    private function salesOf(Inquiry|BackJob $subject): array
    {
        $inquiry = $subject instanceof BackJob ? $subject->inquiry : $subject;

        return array_values($inquiry->salesHandlers()->all());
    }

    /**
     * Each user once, in order.
     *
     * @param  iterable<User|null>  $users
     * @return list<User>
     */
    private function unique(iterable $users): array
    {
        $seen = [];

        foreach ($users as $user) {
            if ($user !== null) {
                $seen[$user->id] ??= $user;
            }
        }

        return array_values($seen);
    }

    public function notifyWithdrawn(User $by, Inquiry|BackJob $subject, QuotationApproval $approval): void
    {
        $this->send($by, $this->asked($approval), $subject, "{$by->name} withdrew the quotation for {$this->name($subject)}.");
    }

    /**
     * Close the quotation still waiting on `$subject`, if any, as withdrawn:
     * the inquiry or back job was cancelled, or the client declined, so there
     * is nothing left to approve. The owner who was asked is told why.
     */
    public function withdrawPending(User $by, Inquiry|BackJob $subject, string $why): void
    {
        $approval = $subject->pendingQuotationApproval()->lockForUpdate()->first();

        if ($approval === null) {
            return;
        }

        $approval->forceFill([
            'status' => QuotationApprovalStatus::Withdrawn,
            'decided_by' => $by->id,
            'decided_at' => Date::now(),
            'decision_note' => $why,
        ])->save();
        $subject->unsetRelation('pendingQuotationApproval');

        $this->send($by, $this->asked($approval), $subject, "The quotation for {$this->name($subject)} no longer needs your approval: {$why}");
    }

    /**
     * Hand the quotations waiting on `$owner` (turned off, archived, or no
     * longer an owner) to every owner: none is named any more, so any of them
     * may decide. They are asked in the bell and by email, and whoever
     * submitted it is told.
     */
    public function releaseFrom(User $owner, User $by): void
    {
        $approvals = QuotationApproval::query()
            ->where('approver_id', $owner->id)
            ->where('status', QuotationApprovalStatus::Pending->value)
            ->with(['inquiry', 'backJob', 'requestedBy'])
            ->lockForUpdate()
            ->get();

        foreach ($approvals as $approval) {
            $approval->forceFill(['approver_id' => null])->save();
            $subject = $approval->inquiry ?? $approval->backJob;

            if ($subject === null) {
                continue;
            }

            $revision = ($subject->quote_revision ?? 0) + 1;
            $this->send($by, $this->approvers(), $subject, "{$owner->name} can no longer approve the quotation for {$this->name($subject)}: any owner may approve or reject it now.");
            $this->send($by, [$approval->requestedBy], $subject, "{$owner->name} can no longer approve your quotation for {$this->name($subject)}: it now waits for any owner.");

            foreach ($this->approvers() as $recipient) {
                if ($recipient->email_verified_at !== null) {
                    $recipient->notify(new QuotationAwaitingApprovalNotification($subject, $approval, $approval->requestedBy->name ?? 'Sales', $revision));
                }
            }
        }
    }

    /**
     * Who a quotation asks to decide: the owner sales named, else (with no
     * owner in the studio) whoever may approve.
     *
     * @return list<User>
     */
    private function asked(QuotationApproval $approval): array
    {
        $approver = $approval->approver_id === null ? null : $approval->approver()->first();

        return $approver !== null ? [$approver] : $this->approvers();
    }

    /**
     * Who may approve a quotation and is still with the studio.
     *
     * @return list<User>
     */
    public function approvers(): array
    {
        return array_values(User::permission(Permission::InquiriesQuotationsApprove->value)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->get()
            ->all());
    }

    private function name(Inquiry|BackJob $subject): string
    {
        return $subject instanceof BackJob ? "back job {$subject->reference}" : "inquiry {$subject->reference}";
    }

    /**
     * Linked to the inquiry (a back job's, its Back jobs tab), never to the one
     * who acted.
     *
     * @param  iterable<User|null>  $recipients
     */
    private function send(User $by, iterable $recipients, Inquiry|BackJob $subject, string $body): void
    {
        $to = [];

        foreach ($recipients as $recipient) {
            if ($recipient !== null && $recipient->id !== $by->id) {
                $to[] = $recipient;
            }
        }

        if ($to !== []) {
            $this->notifications->send($to, NotificationType::Inquiry, $subject instanceof BackJob ? $subject->inquiry_id : $subject->id, $body);
        }
    }
}
