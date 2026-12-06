<?php

namespace App\Data;

use App\Enums\Role;
use App\Models\User;

/**
 * Which inquiries, visits and group chats a staff member reads, from their
 * roles: the union of what each role reads (Role::seesEveryInquiry() and the
 * rest), so a user with two roles reads what either would. A user with no
 * role that reads anything reads nothing.
 *
 * The stage clauses (accounting's and logistics' whole book, and the service
 * coordinators' closed inquiries) admit a user to an inquiry but not to its
 * group chat: chats ask withoutStage(), so only the assigned member of those
 * teams, and the inquiry's own coordinator, reads the inquiry's conversation.
 *
 * The SQL scopes (Inquiry::scopeVisibleTo(), Schedule::scopeVisibleTo(),
 * Conversation::scopeVisibleToStaff()) and the checks on one loaded row
 * (Inquiry::isVisibleTo(), Schedule::isVisibleTo()) are both built from this,
 * so a list and a policy answer alike. A client's own inquiries, visits and
 * chats are not decided here.
 */
final readonly class StaffVisibility
{
    public function __construct(
        /** Every inquiry, visit and group chat: the admin and the owner. */
        public bool $everything = false,
        /** The inquiries of the leads the user holds. */
        public bool $leadInquiries = false,
        /** The inquiries the user opened. */
        public bool $createdInquiries = false,
        /** The inquiries the user is assigned to. */
        public bool $assignedInquiries = false,
        /** The walk-in inquiries the user owns (`inquiries.owner_user_id`). */
        public bool $ownedInquiries = false,
        /** The closed inquiries the user is the service coordinator of (`inquiries.coordinator_id`). */
        public bool $coordinatedInquiries = false,
        /** Every inquiry at accounting's stage, assigned or not (Inquiry::scopeAtAccountingStage()). */
        public bool $accountingStage = false,
        /** Every inquiry whose logistics has started, assigned or not (Inquiry::scopeAtLogisticsStage()). */
        public bool $logisticsStage = false,
        /** Every closed inquiry (Inquiry::scopeClosed()): the service coordinator. */
        public bool $closedStage = false,
        /** The visits booked outside an inquiry it handles: booked, assigned or queued (marketing). */
        public bool $handledVisits = false,
        /** The visits booked outside an inquiry assigned to it (sales). */
        public bool $assignedVisits = false,
    ) {}

    public static function for(User $user): self
    {
        $roles = $user->getRoleNames()
            ->map(fn (string $name): ?Role => Role::tryFrom($name))
            ->filter();

        return new self(
            everything: $roles->contains(fn (Role $role): bool => $role->seesEveryInquiry()),
            leadInquiries: $roles->contains(fn (Role $role): bool => $role->seesLeadInquiries()),
            createdInquiries: $roles->contains(fn (Role $role): bool => $role->seesCreatedInquiries()),
            assignedInquiries: $roles->contains(fn (Role $role): bool => $role->seesAssignedInquiries()),
            ownedInquiries: $roles->contains(fn (Role $role): bool => $role->seesOwnedInquiries()),
            coordinatedInquiries: $roles->contains(fn (Role $role): bool => $role->seesCoordinatedInquiries()),
            accountingStage: $roles->contains(fn (Role $role): bool => $role->seesAccountingStageInquiries()),
            logisticsStage: $roles->contains(fn (Role $role): bool => $role->seesLogisticsStageInquiries()),
            closedStage: $roles->contains(fn (Role $role): bool => $role->seesClosedInquiries()),
            handledVisits: $roles->contains(fn (Role $role): bool => $role->seesHandledVisits()),
            assignedVisits: $roles->contains(fn (Role $role): bool => $role->seesAssignedVisits()),
        );
    }

    /**
     * The same, without the stage clauses: what decides an inquiry's group
     * chat, which a team member reads only when assigned to the inquiry.
     */
    public function withoutStage(): self
    {
        return new self(
            everything: $this->everything,
            leadInquiries: $this->leadInquiries,
            createdInquiries: $this->createdInquiries,
            assignedInquiries: $this->assignedInquiries,
            ownedInquiries: $this->ownedInquiries,
            coordinatedInquiries: $this->coordinatedInquiries,
            handledVisits: $this->handledVisits,
            assignedVisits: $this->assignedVisits,
        );
    }

    /** Whether no clause reads any inquiry, so the answer is none at all. */
    public function seesNoInquiry(): bool
    {
        return ! $this->everything && ! $this->leadInquiries && ! $this->createdInquiries && ! $this->assignedInquiries && ! $this->ownedInquiries
            && ! $this->coordinatedInquiries && ! $this->accountingStage && ! $this->logisticsStage && ! $this->closedStage;
    }
}
