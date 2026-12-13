<?php

namespace App\Repositories\Eloquent;

use App\Enums\BackJobHistoryTrack;
use App\Enums\BackJobScheduleStatus;
use App\Enums\BackJobStatusGroup;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\BackJobFile;
use App\Models\BackJobSchedule;
use App\Models\BackJobStatusHistory;
use App\Models\Inquiry;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EloquentBackJobRepository implements BackJobRepositoryInterface
{
    /** The Backlog's filter, the owner's only: quotations waiting for them. */
    public const AWAITING_MY_APPROVAL = 'awaiting_my_approval';

    /** What a row of the list, and the policy behind its actions, reads. */
    private const LIST_RELATIONS = [
        'inquiry',
        'inquiry.clientRecord:id,full_name',
        'inquiry.client:id,name',
        'inquiry.lead:id,marketing_user_id',
        'inquiry.handlers:inquiry_id,user_id',
        'coordinator:id,name',
        'logistics:id,name',
        'schedules',
        // Whether a quotation waits for the owner (BackJobStatusRules::targetsFor()).
        'pendingQuotationApproval:id,back_job_id,approver_id',
    ];

    public function paginateForStaff(?string $escapedSearch, User $user, string $status, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->filtered(BackJob::query()->visibleTo($user), $user, $status)
            ->when($escapedSearch !== null, function (Builder $query) use ($escapedSearch): void {
                $pattern = "%{$escapedSearch}%";

                $query->where(function (Builder $query) use ($pattern): void {
                    $query->where('back_jobs.reference', 'ILIKE', $pattern)
                        ->orWhere('back_jobs.title', 'ILIKE', $pattern)
                        ->orWhereHas('inquiry', fn (Builder $inquiry) => $inquiry->where('reference', 'ILIKE', $pattern)
                            ->orWhereHas('clientRecord', fn (Builder $client) => $client->where('full_name', 'ILIKE', $pattern))
                            ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'ILIKE', $pattern)));
                });
            })
            ->withDisplayStatus()
            ->withMax('history as last_changed_at', 'changed_at')
            ->withSum('payments as paid_total', 'amount')
            ->with(self::LIST_RELATIONS)
            ->orderByDesc('back_jobs.created_at')
            ->orderByDesc('back_jobs.id')
            ->paginate($perPage, page: $page);
    }

    public function countWaitingOn(User $user): ?int
    {
        return BackJob::waitingStatusesFor($user) === null
            ? null
            : BackJob::query()->visibleTo($user)->waitingOn($user)->count();
    }

    public function findVisibleByReference(User $user, string $reference): ?BackJob
    {
        return $this->detailsQuery($user, $reference)->first();
    }

    public function findVisibleByReferenceForUpdate(User $user, string $reference): ?BackJob
    {
        $id = BackJob::query()->visibleTo($user)->where('reference', $reference)->value('id');

        if ($id === null) {
            return null;
        }

        BackJob::query()->whereKey($id)->lockForUpdate()->first();

        return $this->detailsQuery($user, $reference)->first();
    }

    public function forInquiry(Inquiry $inquiry, User $viewer): Collection
    {
        return BackJob::query()
            ->where('inquiry_id', $inquiry->id)
            ->visibleTo($viewer)
            ->withMax('history as last_changed_at', 'changed_at')
            ->withSum('payments as paid_total', 'amount')
            ->with(['coordinator:id,name', 'logistics:id,name', 'schedules', 'files', 'payments', 'history.changedBy:id,name', 'history.changedBy.roles', 'history.subject:id,name', 'history.schedule'])
            ->orderByDesc('id')
            ->get();
    }

    public function loggableInquiries(User $user, ?string $escapedSearch, int $limit): Collection
    {
        return Inquiry::query()
            ->visibleTo($user)
            ->closed()
            ->whereNotNull('coordinator_id')
            ->unless($user->hasRole(Role::Owner->value) || $user->hasRole(Role::superAdmin()->value), fn (Builder $query) => $query->where('coordinator_id', $user->id))
            ->when($escapedSearch !== null, function (Builder $query) use ($escapedSearch): void {
                $pattern = "%{$escapedSearch}%";

                $query->where(fn (Builder $query) => $query->where('reference', 'ILIKE', $pattern)
                    ->orWhere('name', 'ILIKE', $pattern)
                    ->orWhereHas('clientRecord', fn (Builder $client) => $client->where('full_name', 'ILIKE', $pattern))
                    ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'ILIKE', $pattern)));
            })
            ->with(['clientRecord:id,full_name', 'client:id,name'])
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function approvedVisitsBetween(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return BackJobSchedule::query()
            ->where('status', BackJobScheduleStatus::Approved)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->whereHas('backJob', fn (Builder $backJob) => $backJob->visibleTo($user)->whereNull('cancelled_at'))
            ->with(['backJob:id,reference,title,inquiry_id', 'backJob.inquiry:id,reference,client_id,client_record_id', 'backJob.inquiry.clientRecord:id,full_name', 'backJob.inquiry.client:id,name'])
            ->orderBy('starts_at')
            ->get();
    }

    public function create(array $attributes): BackJob
    {
        return BackJob::query()->create($attributes);
    }

    public function addFile(BackJob $backJob, array $attributes): BackJobFile
    {
        return $backJob->files()->create($attributes);
    }

    /**
     * @param  Builder<BackJob>  $query
     * @return Builder<BackJob>
     */
    private function filtered(Builder $query, User $user, string $status): Builder
    {
        if ($status === 'mine') {
            return $query->waitingOn($user);
        }

        if ($status === self::AWAITING_MY_APPROVAL && $user->hasRole(Role::Owner->value)) {
            return $query->awaitingApprovalBy($user);
        }

        $group = BackJobStatusGroup::tryFrom($status);

        return $group === null ? $query : $query->inStatusGroup($group);
    }

    /** @return Builder<BackJob> */
    private function detailsQuery(User $user, string $reference): Builder
    {
        return BackJob::query()
            ->visibleTo($user)
            ->where('reference', $reference)
            ->withMax('history as last_changed_at', 'changed_at')
            ->withSum('payments as paid_total', 'amount')
            ->with([
                ...self::LIST_RELATIONS,
                'inquiry.coordinator:id,name',
                'createdBy:id,name',
                'scopeDecidedBy:id,name',
                'files',
                'files.uploadedBy:id,name',
                'payments',
                'schedules.proposedBy:id,name',
                'schedules.decidedBy:id,name',
                // The quotations submitted for the owner: the panel and the activity log.
                'quotationApprovals.requestedBy:id,name',
                'quotationApprovals.requestedBy.roles',
                'quotationApprovals.decidedBy:id,name',
                'quotationApprovals.approver:id,name',
                'quotationApprovals.decidedBy.roles',
                'history.changedBy:id,name',
                'history.changedBy.roles',
                'history.subject:id,name',
                'history.schedule',
            ]);
    }

    public function nextReferenceNumber(): int
    {
        return (int) DB::selectOne("SELECT nextval('back_job_reference_seq') AS number")->number;
    }

    public function reassignOpen(Inquiry $inquiry, int $coordinatorId, ?int $changedBy, CarbonInterface $changedAt): int
    {
        $backJobs = BackJob::query()
            ->where('inquiry_id', $inquiry->id)
            ->where('coordinator_id', '!=', $coordinatorId)
            ->open()
            ->lockForUpdate()
            ->get();

        foreach ($backJobs as $backJob) {
            $backJob->forceFill(['coordinator_id' => $coordinatorId])->save();
            $this->recordHistory($backJob, BackJobHistoryTrack::Assignment, null, 'coordinator', $changedBy, $changedAt, subjectUserId: $coordinatorId);
        }

        return $backJobs->count();
    }

    public function recordHistory(
        BackJob $backJob,
        BackJobHistoryTrack $track,
        ?string $from,
        ?string $to,
        ?int $changedBy,
        CarbonInterface $changedAt,
        ?string $note = null,
        ?int $subjectUserId = null,
        ?int $scheduleId = null,
    ): BackJobStatusHistory {
        return BackJobStatusHistory::query()->create([
            'back_job_id' => $backJob->id,
            'track' => $track,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $changedBy,
            'subject_user_id' => $subjectUserId,
            'back_job_schedule_id' => $scheduleId,
            'note' => $note,
            'changed_at' => $changedAt,
        ]);
    }
}
