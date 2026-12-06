<?php

namespace App\Repositories\Contracts;

use App\Enums\BackJobHistoryTrack;
use App\Models\BackJob;
use App\Models\BackJobFile;
use App\Models\BackJobSchedule;
use App\Models\BackJobStatusHistory;
use App\Models\Inquiry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface BackJobRepositoryInterface
{
    /**
     * The Backlog list: the back jobs this staff member reads, under the
     * Status filter (`mine`, a BackJobStatusGroup value, or `all`), matching
     * the search, newest first, with the display status selected.
     *
     * @return LengthAwarePaginator<int, BackJob>
     */
    public function paginateForStaff(?string $escapedSearch, User $user, string $status, int $perPage, int $page): LengthAwarePaginator;

    /** How many back jobs wait on this staff member (Needs my action), or null for a role none waits on. */
    public function countWaitingOn(User $user): ?int;

    /** One back job this staff member reads, with what its page shows. */
    public function findVisibleByReference(User $user, string $reference): ?BackJob;

    /** The same, with its row locked for an update. */
    public function findVisibleByReferenceForUpdate(User $user, string $reference): ?BackJob;

    /**
     * The back jobs of one inquiry, newest first, with what its Back jobs tab
     * shows.
     *
     * @return Collection<int, BackJob>
     */
    public function forInquiry(Inquiry $inquiry, User $viewer): Collection;

    /**
     * The closed inquiries a back job may be logged on by this staff member:
     * those they coordinate (every closed one with a coordinator for the
     * owner), matching the search, newest first.
     *
     * @return Collection<int, Inquiry>
     */
    public function loggableInquiries(User $user, ?string $escapedSearch, int $limit): Collection;

    /**
     * The approved visits starting in [`$from`, `$to`) of the open back jobs
     * this staff member reads, soonest first, with their back job, its
     * inquiry and client.
     *
     * @return Collection<int, BackJobSchedule>
     */
    public function approvedVisitsBetween(User $user, CarbonInterface $from, CarbonInterface $to): Collection;

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): BackJob;

    /** @param  array<string, mixed>  $attributes */
    public function addFile(BackJob $backJob, array $attributes): BackJobFile;

    /** The next value of the `back_job_reference_seq` sequence. */
    public function nextReferenceNumber(): int;

    /**
     * Give the inquiry's open back jobs to its new coordinator, by
     * `$changedBy`, each with an `assignment` entry in its log. Returns how
     * many moved.
     */
    public function reassignOpen(Inquiry $inquiry, int $coordinatorId, ?int $changedBy, CarbonInterface $changedAt): int;

    /** One entry of a back job's activity log. */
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
    ): BackJobStatusHistory;
}
