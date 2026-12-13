<?php

namespace App\Models;

use App\Enums\QuotationApprovalStatus;
use App\Enums\SalesStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A quotation sales submitted for an inquiry or an out-of-scope back job,
 * waiting for (or past) the owner's decision. The quote move it asks for is
 * made only on approval (QuotationApprovalService).
 *
 * @property int $id
 * @property int|null $inquiry_id
 * @property int|null $back_job_id
 * @property SalesStatus $to_status Quoted or revision.
 * @property string $quoted_total
 * @property string $note
 * @property QuotationApprovalStatus $status
 * @property int|null $requested_by
 * @property Carbon $requested_at
 * @property int|null $approver_id The owner sales named to approve it; null when the studio had none.
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note Required when rejected.
 * @property string $disk
 * @property string $path
 * @property string $stored_name
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $sha256
 * @property int|null $inquiry_file_id
 * @property int|null $back_job_file_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class QuotationApproval extends Model
{
    protected function casts(): array
    {
        return [
            'to_status' => SalesStatus::class,
            'status' => QuotationApprovalStatus::class,
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'size_bytes' => 'integer',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === QuotationApprovalStatus::Pending;
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Whether `$user` is the owner it asks to decide: the one sales named, or anyone when it named none. */
    public function isAskedOf(User $user): bool
    {
        return $this->approver_id === null || $this->approver_id === $user->id;
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
