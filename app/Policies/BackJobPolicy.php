<?php

namespace App\Policies;

use App\Enums\InquiryStatusTrack;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\User;

/**
 * Who may take each step on a back job, on the permission its route checks.
 * Whether its state allows the step is BackJobStatusRules's, checked beside
 * this, because the admin passes every ability here through `Gate::before`.
 *
 * Everyone has to read the back job, which is reading its inquiry
 * (Inquiry::isVisibleTo()). On top of the permission:
 * - the coordinator's steps (edit, cancel, hand off, decide a visit) are the
 *   back job's own coordinator's;
 * - the scope and the quotation are the inquiry's sales handler's (its
 *   owner);
 * - payment is any accounting member's, and visits and the process any
 *   logistics member's.
 *
 * The owner stands in for the coordinator and the sales handler, so nothing
 * waits on someone who is away.
 */
class BackJobPolicy
{
    public function view(User $user, BackJob $backJob): bool
    {
        return $user->can(Permission::BacklogView->value) && $backJob->isVisibleTo($user);
    }

    public function update(User $user, BackJob $backJob): bool
    {
        return $this->asCoordinator($user, $backJob, Permission::BacklogEdit);
    }

    public function cancel(User $user, BackJob $backJob): bool
    {
        return $this->asCoordinator($user, $backJob, Permission::BacklogCancel);
    }

    public function handOff(User $user, BackJob $backJob): bool
    {
        return $this->asCoordinator($user, $backJob, Permission::BacklogAssign);
    }

    public function decideSchedule(User $user, BackJob $backJob): bool
    {
        return $this->asCoordinator($user, $backJob, Permission::BacklogScheduleApprove);
    }

    public function decideScope(User $user, BackJob $backJob): bool
    {
        return $this->asSalesHandler($user, $backJob, Permission::BacklogScope);
    }

    public function proposeSchedule(User $user, BackJob $backJob): bool
    {
        return $user->can(Permission::BacklogSchedulePropose->value) && $this->view($user, $backJob);
    }

    /**
     * Approve or reject the quotation waiting on it: the owner sales named
     * (any owner when it named none), and the admin (Gate::before).
     */
    public function decideQuotation(User $user, BackJob $backJob): bool
    {
        return $user->can(Permission::InquiriesQuotationsApprove->value)
            && ($backJob->pendingQuotationApproval()->first()?->isAskedOf($user) ?? true)
            && $this->view($user, $backJob);
    }

    /** See a quotation waiting for the owner, and open its PDF: the owners, and whoever quotes it. */
    public function viewPendingQuotation(User $user, BackJob $backJob): bool
    {
        return ($user->can(Permission::InquiriesQuotationsApprove->value) && $this->view($user, $backJob))
            || $this->withdrawQuotation($user, $backJob);
    }

    /** Take back a quotation before the owner decides it: whoever quotes it. */
    public function withdrawQuotation(User $user, BackJob $backJob): bool
    {
        return $this->asSalesHandler($user, $backJob, Permission::BacklogStatusSales);
    }

    /** Move one of its tracks: sales by the sales handler, payment and process by their team. */
    public function updateStatus(User $user, BackJob $backJob, InquiryStatusTrack $track): bool
    {
        $permission = Permission::forBackJobTrack($track);

        return $track === InquiryStatusTrack::Sales
            ? $this->asSalesHandler($user, $backJob, $permission)
            : $user->can($permission->value) && $this->view($user, $backJob);
    }

    private function asCoordinator(User $user, BackJob $backJob, Permission $permission): bool
    {
        return $user->can($permission->value)
            && ($backJob->coordinator_id === $user->id || $user->hasRole(Role::Owner->value))
            && $this->view($user, $backJob);
    }

    private function asSalesHandler(User $user, BackJob $backJob, Permission $permission): bool
    {
        return $user->can($permission->value)
            && ($backJob->inquiry->isSalesHandler($user) || $user->hasRole(Role::Owner->value))
            && $this->view($user, $backJob);
    }
}
