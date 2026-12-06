<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One time a closed inquiry was given a service coordinator: the first, or a
 * change by the owner or the admin. Never changed (the
 * inquiry_coordinator_assignments_immutable trigger). The inquiry's current
 * coordinator is `inquiries.coordinator_id`; this is the activity log's record
 * of how it got there.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $coordinator_id
 * @property int|null $previous_coordinator_id Who they replaced; null for the first.
 * @property int|null $assigned_by
 * @property Carbon $assigned_at
 */
#[Fillable(['inquiry_id', 'coordinator_id', 'previous_coordinator_id', 'assigned_by', 'assigned_at'])]
class InquiryCoordinatorAssignment extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function previousCoordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_coordinator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
