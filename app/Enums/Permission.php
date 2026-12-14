<?php

namespace App\Enums;

/**
 * What a user may be granted, as `resource.action`.
 *
 * Permissions are granted to roles, never to users directly, so this enum is
 * the whole vocabulary the app authorizes against: RolePermissionSeeder creates
 * every case, the routes guard with them, and the shared `auth.permissions`
 * Inertia prop hands them to the sidebar. Nothing outside this file spells one
 * out as a string.
 *
 * Most are a `view` permission naming a page of its own, so a permission here
 * is usually a guarantee that the sidebar has an entry for it.
 * `ProfileScheduleView` is the first exception and `HomeShowcasesView` the second:
 * each is a view permission with no sidebar entry, naming a place reached from
 * another page rather than a page of its own. `ProfileScheduleView` names the
 * schedule as reached from the Profile page rather than from the Management
 * group, so it says which door a role was given rather than which pages it may
 * see. `HomeShowcasesView` names the showcase profile and the stone profile
 * nested under it, both reached from the Home page, and the entry for that
 * page belongs to `HomeView`.
 * Every other case is an action permission: it guards something a user does
 * rather than somewhere they go, so a route names it and a page shows the
 * button for it only to a reader who holds it. Some guard a page reached by
 * doing (`InquiriesCreate`, the stepper); most guard a page's writes beside
 * its view permission: `SavedManage` saving a stone, `ScheduleCreate` and the
 * other `schedule.*` booking and moving visits, the `inquiries.status.*`
 * moving an inquiry along, the `backlog.*` working a back job, and each
 * admin page's `create`, `update` and `archive` (accounts, brands, showcases,
 * products and their lists, services).
 * resources/js/layouts/workspace-layout.tsx mirrors every case.
 *
 * The inquiry details page has no permission of its own. It hangs off whichever
 * list the user reads their inquiries on, the way the stepper does, so it is
 * reached by holding `inquiries.view` or `quotations.view` — the permission
 * that guards the list it sits under is what admits the reader to it.
 */
enum Permission: string
{
    case HomeView = 'home.view';
    case OverviewView = 'overview.view';
    case SavedView = 'saved.view';
    case SalesView = 'sales.view';
    case QuotationsView = 'quotations.view';
    case InquiriesView = 'inquiries.view';
    case ScheduleView = 'schedule.view';
    case MessagesView = 'messages.view';
    case BrandsView = 'brands.view';
    case ProductsView = 'products.view';
    case ServicesView = 'services.view';
    case AccountsView = 'accounts.view';
    case ShowcasesView = 'showcases.view';
    case ProfileView = 'profile.view';

    /**
     * The Leads page: marketing's record of each client, with the lead's
     * status (idle, won, lost) and the inquiries linked to it. Marketing's
     * alone; the super-admin passes every check anyway.
     */
    case LeadsView = 'leads.view';

    /** Marking a lead won or lost, from the Leads page: marketing's. */
    case LeadsUpdate = 'leads.update';

    /**
     * The schedule as reached from the Profile page, at /profile/schedule.
     *
     * The same page `ScheduleView` guards is on show at two URLs, and each role is
     * given one of them rather than both: a client reads their visits from
     * their Profile page and has no Schedule in their sidebar, while the staff who
     * read the week reach it from the sidebar and are not offered the Profile
     * door. Two permissions rather than one so each door can be given on its
     * own, and because a role check is not how anything here authorizes.
     *
     * It is a `view` permission, so it names a place, but it is one of the two
     * view permissions with no sidebar entry: the entry for that page belongs
     * to `ScheduleView`, and holding this one is what puts the button on the
     * Profile hub.
     */
    case ProfileScheduleView = 'profile-schedule.view';

    /**
     * The client's own address book (Addresses) under the Profile hub.
     *
     * Like `ProfileScheduleView`, a view permission with no sidebar entry: the
     * row on the Profile hub is the door. It is granted to the client alone,
     * since `inquiries.create` is also held by staff and cannot say who is
     * sending their own inquiry. The super-admin reaches it through
     * `Gate::before`, as it reaches every other page.
     */
    case ProfileAddressesView = 'profile-addresses.view';

    /**
     * The stone profile reached from the Home feed at `/home/{stone}`.
     *
     * Separated from `home.view` to keep each page with its own permission,
     * allowing granular control of which pages a role may access.
     *
     * It is given to the client, who reads the portfolio, and to the
     * super-admin for consistency with the rest of the matrix even though
     * `Gate::before` bypasses the check for them anyway.
     */
    case HomeStoneView = 'home-stone.view';

    /**
     * Published showcase profiles, at `/home/{showcase}`.
     *
     * A showcase is reached from a brand's page. It is a `view` permission, so it
     * names a place, but like `ProfileScheduleView` it has no sidebar entry: the
     * entry for the Home page belongs to `HomeView`, and holding this one is
     * what lets a reader open individual showcase profiles.
     *
     * It is given to the client, who reads the portfolio, and to the
     * super-admin for consistency with the rest of the matrix even though
     * `Gate::before` bypasses the check for them anyway.
     */
    case HomeShowcasesView = 'home-showcases.view';

    /**
     * The stone profile reached from the Saved page at `/saved/{stone}`.
     *
     * Separated from `saved.view` to keep each page with its own permission,
     * allowing granular control of which pages a role may access.
     *
     * It is given to the client, who manages their saved collection, and to the
     * super-admin for consistency with the rest of the matrix even though
     * `Gate::before` bypasses the check for them anyway.
     */
    case SavedStoneView = 'saved-stone.view';

    /**
     * The showcase profile reached from a saved stone at `/saved/{stone}/{showcase}`.
     *
     * Separated from `saved.view` to keep each nested page with its own permission.
     * Allows granular control of which saved nested pages a role may access.
     *
     * It is given to the client and super-admin for consistency.
     */
    case SavedShowcasesView = 'saved-showcases.view';

    case InquiriesCreate = 'inquiries.create';

    /**
     * The staff Inquire flow's Platform branch: find a client's Regray account
     * and open the inquiry under their lead (`inquiry.inquire.accounts`,
     * `leads.inquiries.store`), returning customers included. Marketing's, which
     * then assigns the inquiry's members. Sales opens inquiries only for direct
     * (walk-in) clients, so it is never asked Platform or Direct.
     */
    case InquiriesCreatePlatform = 'inquiries.create.platform';

    /**
     * Changing an inquiry's project from the Inquiry list (Edit): its name,
     * location, notes, service, stones and answers. Never the client
     * or a status.
     */
    case InquiriesEdit = 'inquiries.edit';

    /** Moving an inquiry's sales status (Update Status): sales'. */
    case InquiriesStatusSales = 'inquiries.status.sales';

    /** Moving an inquiry's payment status: accounting's. */
    case InquiriesStatusPayment = 'inquiries.status.payment';

    /** Moving an inquiry's logistics (process) status: logistics'. */
    case InquiriesStatusProcess = 'inquiries.status.process';

    /**
     * Picking an inquiry's service coordinator: logistics on a closed inquiry
     * that has none (an inquiry closed before coordinators existed), the owner
     * also changing one (InquiryPolicy::assignCoordinator()). Closing an
     * inquiry picks one too, under `inquiries.status.process`.
     */
    case InquiriesCoordinator = 'inquiries.coordinator';

    /**
     * Approving or rejecting a quotation sales has submitted, an inquiry's or
     * an out-of-scope back job's, before it reaches the client
     * (QuotationApprovalService): the owner's.
     */
    case InquiriesQuotationsApprove = 'inquiries.quotations.approve';

    /**
     * The Backlog page: the back jobs (a client's after-sales concerns) on
     * closed inquiries, and each back job's page. Which back jobs is the
     * inquiry's visibility (BackJob::scopeVisibleTo()).
     */
    case BacklogView = 'backlog.view';

    /** Logging a back job on a closed inquiry: the inquiry's service coordinator's. */
    case BacklogCreate = 'backlog.create';

    /** Changing a back job's concern before sales has decided its scope: its coordinator's. */
    case BacklogEdit = 'backlog.edit';

    /** Withdrawing a back job, with a reason, before work or payment starts: its coordinator's. */
    case BacklogCancel = 'backlog.cancel';

    /** Deciding whether a back job is in the original scope or needs a quotation: the inquiry's sales'. */
    case BacklogScope = 'backlog.scope';

    /** Giving a back job to logistics once it is in scope or paid: its coordinator's. */
    case BacklogAssign = 'backlog.assign';

    /** Proposing when a back job will be done: logistics'. */
    case BacklogSchedulePropose = 'backlog.schedule.propose';

    /** Approving or rejecting logistics' proposed schedule: the back job's coordinator's. */
    case BacklogScheduleApprove = 'backlog.schedule.approve';

    /** Moving an out-of-scope back job's sales status (its quotation): sales'. */
    case BacklogStatusSales = 'backlog.status.sales';

    /** Moving an out-of-scope back job's payment status: accounting's. */
    case BacklogStatusPayment = 'backlog.status.payment';

    /** Moving a back job's process status once its schedule is approved: logistics'. */
    case BacklogStatusProcess = 'backlog.status.process';

    /**
     * Booking an appointment: a client for themselves, marketing for a client
     * it may find (User::scopeClientsVisibleTo()), assigned at once to a sales
     * member who confirms it. Sales does not book.
     */
    case ScheduleCreate = 'schedule.create';

    /**
     * Updating an appointment (date, time, purpose, notes, with a reason). A
     * client holds it for their own bookings alone (SchedulePolicy); among staff
     * only marketing does. Never an inquiry's visit, which follows its inquiry.
     */
    case ScheduleUpdate = 'schedule.update';

    /**
     * Cancelling an appointment, with a reason. A client's own bookings only
     * (SchedulePolicy); among staff, marketing's.
     */
    case ScheduleCancel = 'schedule.cancel';

    /**
     * Assigning a pending appointment to a sales member, who then confirms or
     * declines it: marketing's.
     */
    case ScheduleAssign = 'schedule.assign';

    /**
     * Confirming or declining (with a reason) an appointment assigned to you:
     * sales'. Only the sales member it is assigned to (SchedulePolicy).
     */
    case ScheduleConfirm = 'schedule.confirm';

    /** Marking a confirmed appointment as attended or not attended: marketing's and sales'. */
    case ScheduleAttend = 'schedule.attend';

    /**
     * Saving and unsaving a stone.
     *
     * A client and admin may add or remove stones from their saved collection.
     * The page permission `saved.view` still gates reading the page; this action
     * permission gates the write endpoints so a reader cannot write.
     */
    case SavedManage = 'saved.manage';

    /**
     * Starting a group chat from the Inbox page: a name, some staff and one
     * client. An action permission, so it guards the endpoint and the "New
     * group" button rather than a page.
     */
    case ConversationsCreate = 'conversations.create';

    /**
     * Being in the Regray Team pool: seeing every unassigned client thread and
     * claiming one. Whoever claims a thread is the only staff member who may
     * answer it, for good: a claim is never released or reassigned.
     */
    case SupportClaim = 'support.claim';

    /**
     * Adding a staff account from the Accounts page, with the temporary
     * password (config/accounts.php). An action permission: it guards the
     * endpoint and the Add account button, not a page. The admin's alone.
     */
    case AccountsCreate = 'accounts.create';

    /**
     * Changing an account from the Accounts page: its name, email, a staff
     * account's role, and whether it is active. The admin's alone.
     * AccountService refuses turning off your own account or the last
     * active admin, whoever asks.
     */
    case AccountsUpdate = 'accounts.update';

    /**
     * Archiving an account from the Accounts page: it leaves the list and can
     * never sign in again. The admin's alone, with the same guards as
     * turning an account off.
     */
    case AccountsArchive = 'accounts.archive';

    /**
     * Adding a brand from the Brands page: its name, slug, images, facts and
     * what it makes. An action permission: it guards the endpoint and the Add
     * brand button, not a page. The admin's alone.
     */
    case BrandsCreate = 'brands.create';

    /**
     * Changing a brand from the Brands page, its images included, and whether
     * it is visible on Regray. The admin's alone.
     */
    case BrandsUpdate = 'brands.update';

    /**
     * Archiving a brand from the Brands page: it leaves the page and goes
     * offline everywhere, and its stones and furniture with it. Saved items
     * and past inquiries keep them. The admin's alone.
     */
    case BrandsArchive = 'brands.archive';

    /**
     * Adding a showcase from the Showcase page: its name, slug, details,
     * thumbnail and gallery, stones and categories. An action permission: it
     * guards the endpoint and the Add showcase button, not a page. The admin's
     * alone.
     */
    case ShowcasesCreate = 'showcases.create';

    /**
     * Changing a showcase from the Showcase page, its images included, and
     * whether it is published on Regray. The admin's alone.
     */
    case ShowcasesUpdate = 'showcases.update';

    /**
     * Archiving a showcase from the Showcase page: it leaves the page and its
     * page goes offline everywhere. Saved showcases keep it. The admin's alone.
     */
    case ShowcasesArchive = 'showcases.archive';

    /**
     * Adding from the Products pages: a stone or a piece of furniture (its
     * details, thumbnail, gallery and, for a stone, its sizes), or an item
     * of a list products are built from (a stone type, size, thickness,
     * finish, edge profile, furniture type, application or care tip). An
     * action permission: it guards the endpoints and the Add buttons, not a
     * page; `products.view` opens the pages. The admin's alone.
     */
    case ProductsCreate = 'products.create';

    /**
     * Changing a product or a list item from the Products pages, its images
     * included, and turning one on or off. The admin's alone.
     */
    case ProductsUpdate = 'products.update';

    /**
     * Archiving a product or a list item from the Products pages. An
     * archived product leaves the pages and its page goes offline
     * everywhere; a list item can be archived only once nothing on Regray
     * uses it. Past inquiries keep both. The admin's alone.
     */
    case ProductsArchive = 'products.archive';

    /**
     * Adding a service or a service type from the Services page: what the
     * Inquire page offers, with what it includes, its stone types and the
     * questions it asks. An action permission: it guards the endpoints and
     * the Add buttons, not a page. The admin's alone.
     */
    case ServicesCreate = 'services.create';

    /**
     * Changing a service or a service type from the Services page, and whether
     * it is offered on the Inquire page. The admin's alone.
     */
    case ServicesUpdate = 'services.update';

    /**
     * Archiving a service or a service type from the Services page: it leaves
     * the page and is no longer offered. Sent inquiries keep it. A type is
     * archived only once none of its services is left. The admin's alone.
     */
    case ServicesArchive = 'services.archive';

    /**
     * The AI Assistant page: a private chat with Claude for business
     * analysis (sales, projects, collections), its saved history included. Each conversation is its owner's alone
     * (AssistantConversationPolicy). Admin, owner and sales.
     */
    case AssistantUse = 'assistant.use';

    /**
     * The AI Assistant's settings: how it behaves, what it may read and its
     * limits. The admin's alone; owner and sales have the chat only.
     */
    case AssistantManage = 'assistant.manage';

    /**
     * The client's Regray Rewards page: their points, membership tier and
     * history, and asking to redeem points. The client's alone.
     */
    case RewardsView = 'rewards.view';

    /**
     * Redemptions: every client's requests to redeem Regray Rewards points.
     * Admin, owner and accounting.
     */
    case RedemptionsView = 'redemptions.view';

    /** Approving or declining a request to redeem points: admin and accounting. */
    case RedemptionsUpdate = 'redemptions.update';

    /**
     * The `can:` middleware string that guards a route with this permission.
     *
     * Laravel hands middleware its parameters as strings, so a route cannot
     * take the enum itself. Building the alias here keeps the `can:` prefix in
     * one place and leaves the route file free of permission literals.
     */
    public function middleware(): string
    {
        return 'can:'.$this->value;
    }

    /**
     * A guard that admits a holder of any one of these permissions.
     *
     * `can:` asks the Gate about a single ability, so a page reachable by more
     * than one permission needs its own guard rather than a joined string. This
     * is what the inquiry details page uses: it hangs off whichever list the
     * reader uses, so either permission is an answer and neither is the wrong
     * one.
     */
    public static function anyOfMiddleware(self ...$permissions): string
    {
        return 'can_any:'.implode(',', array_map(fn (self $permission) => $permission->value, $permissions));
    }

    /**
     * The resource a permission acts on, which is the part before the action.
     */
    public function resource(): string
    {
        return explode('.', $this->value, 2)[0];
    }

    /**
     * The action a permission asks for, which is the part after the resource.
     */
    public function action(): string
    {
        return explode('.', $this->value, 2)[1];
    }

    /** The permission that moves a status track. */
    public static function forStatusTrack(InquiryStatusTrack $track): self
    {
        return match ($track) {
            InquiryStatusTrack::Sales => self::InquiriesStatusSales,
            InquiryStatusTrack::Payment => self::InquiriesStatusPayment,
            InquiryStatusTrack::Process => self::InquiriesStatusProcess,
        };
    }

    /** The permission that moves a back job's status track. */
    public static function forBackJobTrack(InquiryStatusTrack $track): self
    {
        return match ($track) {
            InquiryStatusTrack::Sales => self::BacklogStatusSales,
            InquiryStatusTrack::Payment => self::BacklogStatusPayment,
            InquiryStatusTrack::Process => self::BacklogStatusProcess,
        };
    }

    /**
     * Every permission name, as the seeder and the tests read them.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
