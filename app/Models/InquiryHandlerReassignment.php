<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One time the admin replaced a member of an inquiry's assigned staff with
 * another of the same role (InquiryStaffReassignService). Never changed (the
 * inquiry_handler_reassignments_immutable trigger). The handler row of whoever
 * left is deleted, so this is the activity log's record of who held the part
 * before. Either person may be null once their account is deleted.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property Role $role sales, technical, accounting or logistics.
 * @property int|null $previous_user_id
 * @property int|null $user_id
 * @property int|null $assigned_by
 * @property Carbon $assigned_at
 * @property-read User|null $previousUser
 * @property-read User|null $user
 * @property-read User|null $assignedBy
 */
#[Fillable(['inquiry_id', 'role', 'previous_user_id', 'user_id', 'assigned_by', 'assigned_at'])]
class InquiryHandlerReassignment extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'assigned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function previousUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
