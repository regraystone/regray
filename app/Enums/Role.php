<?php

namespace App\Enums;

/**
 * Who a user is, so they may be granted a bundle of permissions.
 *
 * A role is mostly a bundle: access to a page or an action is checked against
 * a Permission, so a role may be renamed, split or merged without a single
 * route or view having to know. The one exception is which inquiries, visits
 * and group chats a staff member reads (StaffVisibility): that follows the
 * staff member's part in the inquiry, so it is said here, role by role.
 */
enum Role: string
{
    /**
     * The studio's customer, who browses stones, reads their quotations and
     * raises an inquiry. The default a new registration is given.
     */
    case Client = 'client';

    /**
     * The super-admin, who may do anything.
     *
     * AppServiceProvider gives this role a Gate::before() that returns true
     * before any permission is consulted, so it does not need every permission
     * to be listed in the matrix to reach every page. It is listed anyway, so
     * the shared `auth.permissions` prop still describes what it may see.
     */
    case Admin = 'admin';

    /** The studio owner, who reads the commercial side. */
    case Owner = 'owner';

    /**
     * Monitors the work as the owner does, without the commercial side (no
     * Sales page, and the Jobs overview rather than the team's figures):
     * reads every inquiry, visit and group chat.
     */
    case Inspector = 'inspector';

    /** Marketing, who raise inquiries. */
    case Marketing = 'marketing';

    /** Sales, who read and work the pipeline. */
    case Sales = 'sales';

    /** Accounting. */
    case Accounting = 'accounting';

    /** The bench technicians. */
    case Technical = 'technical';

    /** Logistics. */
    case Logistics = 'logistics';

    /**
     * Owns a closed project's after-sales: picked by logistics when it closes
     * an inquiry, joins that inquiry's group chat, logs the client's concerns
     * as back jobs, hands them to logistics and approves logistics' schedules.
     * Reads every closed inquiry (seesClosedInquiries()), and the group chat
     * of the ones it coordinates (seesCoordinatedInquiries()).
     */
    case ServiceCoordinator = 'service_coordinator';

    /**
     * The role whose Gate::before() bypasses every permission check.
     */
    public static function superAdmin(): self
    {
        return self::Admin;
    }

    /**
     * Whether this role bypasses permission checks entirely.
     */
    public function isSuperAdmin(): bool
    {
        return $this === self::superAdmin();
    }

    /** Reads every inquiry, visit and group chat: the admin, and the owner and the inspector, read-only. */
    public function seesEveryInquiry(): bool
    {
        return in_array($this, [self::Admin, self::Owner, self::Inspector], true);
    }

    /**
     * Added to every new group chat as a member, who may chat there: the owner
     * and the inspector (GroupConversationService).
     */
    public function joinsEveryNewGroup(): bool
    {
        return $this === self::Owner || $this === self::Inspector;
    }

    /** Reads the inquiries of the leads it holds (`leads.marketing_user_id`). */
    public function seesLeadInquiries(): bool
    {
        return $this === self::Marketing;
    }

    /** Reads the inquiries it opened for a client (`inquiries.created_by`). */
    public function seesCreatedInquiries(): bool
    {
        return $this === self::Marketing || $this === self::Sales;
    }

    /** Reads the inquiries it is assigned to (`inquiry_handlers`). */
    public function seesAssignedInquiries(): bool
    {
        return in_array($this, [self::Sales, self::Technical, self::Accounting, self::Logistics], true);
    }

    /**
     * Reads every inquiry at accounting's stage (Inquiry::scopeAtAccountingStage()),
     * assigned to it or not, so the whole team works one book. Its group chat
     * is still the assigned member's alone (StaffVisibility::withoutStage()).
     */
    public function seesAccountingStageInquiries(): bool
    {
        return $this === self::Accounting;
    }

    /**
     * Reads every inquiry whose logistics has started (Inquiry::scopeAtLogisticsStage()),
     * assigned to it or not, so the whole team works one book. Its group chat
     * is still the assigned member's alone (StaffVisibility::withoutStage()).
     */
    public function seesLogisticsStageInquiries(): bool
    {
        return $this === self::Logistics;
    }

    /**
     * Reads every closed inquiry (Inquiry::scopeClosed()), so any coordinator
     * may read a back job's project. Its group chat is still the coordinator's
     * picked for it alone (StaffVisibility::withoutStage()).
     */
    public function seesClosedInquiries(): bool
    {
        return $this === self::ServiceCoordinator;
    }

    /**
     * Reads the inquiries it is the coordinator of (`inquiries.coordinator_id`),
     * group chat included: the one clause of the coordinator's that is not a
     * stage clause.
     */
    public function seesCoordinatedInquiries(): bool
    {
        return $this === self::ServiceCoordinator;
    }

    /** Reads the walk-in inquiries it owns (`inquiries.owner_user_id`). */
    public function seesOwnedInquiries(): bool
    {
        return $this === self::Sales;
    }

    /**
     * Reads the visits booked outside an inquiry that it handles: the ones it
     * booked or assigned, and the client bookings in its queue
     * (Schedule::scopeVisibleTo()).
     */
    public function seesHandledVisits(): bool
    {
        return $this === self::Marketing;
    }

    /** Reads the visits booked outside an inquiry that are assigned to it (`schedules.assigned_to`). */
    public function seesAssignedVisits(): bool
    {
        return $this === self::Sales;
    }

    /**
     * What the role is called where a client may read it, as beside a handler's
     * name on the inquiry page. The client has none, being no one's staff, and
     * neither does the admin, which is not a part anyone plays in an inquiry.
     */
    public function label(): ?string
    {
        return match ($this) {
            self::Sales => 'Sales Representative',
            self::Technical => 'Technical Staff',
            self::Accounting => 'Accounting Staff',
            self::Logistics => 'Logistics Representative',
            self::Marketing => 'Marketing',
            self::Owner => 'Owner',
            self::Inspector => 'Inspector',
            self::ServiceCoordinator => 'Service Coordinator',
            self::Admin, self::Client => null,
        };
    }

    /**
     * The roles an admin may give an account from the Accounts page: every
     * staff role. Never the admin, which is made from the console
     * (CreateAdminCommand), nor the client, who signs up for themselves.
     *
     * @return list<self>
     */
    public static function staffRoles(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $role): bool => $role !== self::Admin && $role !== self::Client,
        ));
    }

    /**
     * Every role name, as the seeder and the tests read them.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
