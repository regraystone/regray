<?php

namespace App\Repositories\Contracts;

use App\Data\OverviewRange;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The Overview's figures (OverviewRepository). A `null` person is the whole
 * studio, for the owner's and the admin's totals.
 *
 * A "to do" list comes back as `[count, first rows]`: how many there are, and
 * the oldest few to show.
 */
interface OverviewRepositoryInterface
{
    /** @return array{won: int, value: string, unbilled: string, lost: int, quotations: int, averageDaysToClose: float|null} */
    public function salesResults(?User $rep, OverviewRange $range): array;

    /** @return array<string, array{count: int, total: string}> By undecided sales status. */
    public function salesPipeline(?User $rep): array;

    /** @return array<string, array<string, array{count: int, total: string}>> By bucket start, then `won` or `rejected`. */
    public function salesTrend(?User $rep, OverviewRange $range): array;

    /** @return array{0: int, 1: Collection<int, Schedule>} */
    public function visitsAwaitingConfirmation(User $rep, int $limit): array;

    /** @return array{0: int, 1: Collection<int, Schedule>} */
    public function visitsToMarkAttended(User $rep, CarbonImmutable $now, int $limit): array;

    /** @return array{0: int, 1: Collection<int, Inquiry>} */
    public function staleQuotes(User $rep, CarbonImmutable $now, int $limit): array;

    /** @return array{newLeads: int, received: int, opened: int|null, won: int, lost: int, averageHoursToDecide: float|null, sold: int, soldValue: string} */
    public function marketingResults(?User $marketer, OverviewRange $range): array;

    /** @return array<string, array<string, int>> By bucket start, then `newLeads`, `won` or `lost`. */
    public function marketingTrend(User $marketer, OverviewRange $range): array;

    /** @return array{0: int, 1: Collection<int, Inquiry>} */
    public function idleInquiries(User $marketer, int $limit): array;

    /** @return array{0: int, 1: int, 2: Collection<int, Schedule>} All waiting, how many of them sales declined, the first rows. */
    public function bookingsToAssign(?User $marketer, int $limit): array;

    public function unclaimedSupportChats(): int;

    /** @return array{0: int, 1: Collection<int, Inquiry>} */
    public function awaitingPayment(User $user, int $limit): array;

    /** @return array{0: int, 1: Collection<int, Inquiry>} */
    public function forRefund(?User $user, int $limit): array;

    /**
     * The quotations waiting for the owner's approval, inquiries' and back
     * jobs', oldest first: those sales asked `$owner` to approve (or no one),
     * or every one with no owner given (the admin's).
     *
     * @return array{0: int, 1: Collection<int, QuotationApproval>}
     */
    public function pendingQuotationApprovals(int $limit, ?User $owner = null): array;

    /** @return array<string, int> Open jobs by process status. */
    public function processCounts(User $user): array;

    /** @return array{overdue: int, dueSoon: int} */
    public function dueCounts(?User $user, CarbonImmutable $now, string $timezone): array;

    /**
     * @param  list<ProcessStatus>  $statuses
     * @return array{0: int, 1: Collection<int, Inquiry>}
     */
    public function jobsAt(User $user, array $statuses, int $limit): array;

    /** @return array{0: int, 1: Collection<int, Inquiry>} */
    public function overdueJobs(User $user, CarbonImmutable $now, string $timezone, int $limit): array;

    /** @return Collection<int, Inquiry> */
    public function deadlinesAhead(User $user, CarbonImmutable $now, string $timezone, int $limit): Collection;

    public function completedJobs(User $user, OverviewRange $range): int;

    /** Inquiries the reader sees that first became fully paid within the range. */
    public function fullyPaid(User $user, OverviewRange $range): int;

    /** @return array{0: int, 1: int, 2: Collection<int, Inquiry>} Open, due within the window, the first rows. */
    public function openAssigned(User $user, CarbonImmutable $now, string $timezone, int $limit): array;

    /** @return Collection<int, Schedule> */
    public function upcomingVisits(User $user, CarbonImmutable $now, int $days, int $limit): Collection;

    /** @return array<string, int> Every inquiry by display status. */
    public function pipelineByStatus(): array;

    public function staleInquiries(CarbonImmutable $now): int;

    public function newClients(OverviewRange $range): int;

    /** @return Collection<int, User> */
    public function staff(Role $role): Collection;

    // --- Admin -------------------------------------------------------------

    /** Staff accounts (every role but the client's) opened within the range. */
    public function staffAdded(OverviewRange $range): int;

    /**
     * Every account, as of now. "Can sign in" is active and not archived
     * (User::canSignIn()); clients and staff count only those.
     *
     * @return array{canSignIn: int, clients: int, staff: int, activeThisWeek: int, inactive: int, unverified: int}
     */
    public function accountCounts(CarbonImmutable $now): array;

    /** @return array<string, int> By role name: the accounts that can sign in. Someone with two roles counts under both. */
    public function staffByRole(): array;

    /** @return array{stones: int, brands: int, furniture: int, services: int, showcases: int} What the catalogue shows now. */
    public function catalogueCounts(): array;

    // --- Service coordinator -----------------------------------------------

    /** @return array<string, int> The coordinator's back jobs by display status (BackJobStatus). */
    public function backJobsByStatus(User $coordinator): array;

    /** @return array{logged: int, completed: int} The coordinator's back jobs logged, and completed, within the range. */
    public function backJobResults(User $coordinator, OverviewRange $range): array;

    /** The closed inquiries this person coordinates. */
    public function coordinatedProjects(User $coordinator): int;
}
