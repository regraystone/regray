<?php

namespace App\Models;

use App\Enums\BackJobHistoryTrack;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry of a back job's activity log, never changed (the
 * back_job_status_history_immutable trigger).
 *
 * @property int $id
 * @property int $back_job_id
 * @property BackJobHistoryTrack $track
 * @property string|null $from_status
 * @property string|null $to_status A value of the track's own enum, or null where it has none (logged, edited).
 * @property int|null $changed_by
 * @property int|null $subject_user_id Who it was about: the coordinator given it, the logistics member who took it.
 * @property int|null $back_job_schedule_id
 * @property string|null $note
 * @property Carbon $changed_at
 */
#[Fillable(['back_job_id', 'track', 'from_status', 'to_status', 'changed_by', 'subject_user_id', 'back_job_schedule_id', 'note', 'changed_at'])]
class BackJobStatusHistory extends Model
{
    protected $table = 'back_job_status_history';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'track' => BackJobHistoryTrack::class,
            'changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \Exception('BackJobStatusHistory is immutable');
        });

        static::deleting(function () {
            throw new \Exception('BackJobStatusHistory cannot be deleted');
        });
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    /** @return BelongsTo<BackJobSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BackJobSchedule::class, 'back_job_schedule_id');
    }
}
