<?php

namespace App\Models;

use App\Enums\BackJobScheduleStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A visit logistics proposed for a back job, and the coordinator's decision
 * on it. Only approved ones are shown, on the back job and on the Schedule
 * page.
 *
 * @property int $id
 * @property int $back_job_id
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property BackJobScheduleStatus $status
 * @property int|null $proposed_by
 * @property Carbon $proposed_at
 * @property string|null $proposal_note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note Required when rejected.
 */
#[Fillable(['back_job_id', 'starts_at', 'ends_at', 'status', 'proposed_by', 'proposed_at', 'proposal_note'])]
class BackJobSchedule extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => BackJobScheduleStatus::class,
            'proposed_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
