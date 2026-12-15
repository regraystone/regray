<?php

namespace App\Repositories\Contracts;

use App\Data\InquiryListFilters;
use App\Enums\DocumentType;
use App\Enums\InquiryStatus;
use App\Enums\InquiryStatusTrack;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Enums\SizeUnit;
use App\Enums\ThicknessUnit;
use App\Models\Inquiry;
use App\Models\InquiryFile;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\Lead;
use App\Models\PaymentTransaction;
use App\Models\Service;
use App\Models\Stone;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface InquiryRepositoryInterface
{
    /** The next value of the `inquiry_reference_seq` sequence. */
    public function nextReferenceNumber(): int;

    /**
     * The inquiry has no deadline of its own: its schedule holds the date and
     * time. No role status has started: each stays NULL until its stage does.
     * `lead_id` is the client's open lead, or NULL when they have none yet.
     * `created_by` is the staff member who opened it, NULL when the client sent it.
     *
     * @param  array<string, mixed>  $attributes  The reference, client, lead and creator, its title and its site (InquiryService::siteColumns()); its projects are saveProject()'s.
     */
    public function create(array $attributes): Inquiry;

    public function createStatusHistory(
        Inquiry $inquiry,
        InquiryStatusTrack $track,
        SalesStatus|PaymentStatus|ProcessStatus|null $from,
        SalesStatus|PaymentStatus|ProcessStatus $to,
        ?int $changedBy,
        CarbonInterface $changedAt,
        ?string $note = null,
    ): InquiryStatusHistory;

    /**
     * @param  array{inquiry_project_id?: ?int, document_type: DocumentType, status_history_id?: ?int, revision?: ?int, disk: string, path: string, original_name: string, mime_type: string, size_bytes: int, sha256: ?string, uploaded_by: ?int}  $attributes
     */
    public function addFile(Inquiry $inquiry, array $attributes): InquiryFile;

    /** The inquiry by its reference, whoever's it is, locked until the transaction ends. */
    public function findByReferenceForUpdate(string $reference): ?Inquiry;

    /**
     * The inquiry by its reference, locked until the transaction ends, only
     * when this staff member reads it (Inquiry::scopeVisibleTo()). Null for one
     * they do not read, the same as for one that does not exist.
     */
    public function findVisibleByReferenceForUpdate(User $viewer, string $reference): ?Inquiry;

    /**
     * Assign these staff to the inquiry (`inquiry_handlers`), by `$assignedBy`.
     * Somebody already assigned stays as they were.
     *
     * @param  list<int>  $userIds
     */
    public function addHandlers(Inquiry $inquiry, array $userIds, int $assignedBy, CarbonInterface $assignedAt): void;

    /**
     * Make `$coordinatorId` the closed inquiry's service coordinator, by
     * `$assignedBy`, and record the assignment (who they replaced, if anyone).
     */
    public function assignCoordinator(Inquiry $inquiry, int $coordinatorId, int $assignedBy, CarbonInterface $assignedAt): void;

    /**
     * Replace `$previousUserId` among the inquiry's assigned staff with
     * `$userId`, in `$role`'s part, by `$assignedBy`, and record it. A
     * walk-in's sales owner moves with its sales member. The handler row is
     * deleted and a new one added (a row never changes person).
     */
    public function replaceHandler(Inquiry $inquiry, Role $role, int $previousUserId, int $userId, int $assignedBy, CarbonInterface $assignedAt): void;

    /**
     * A payment received: as accounting recorded it, or, with no one
     * recording it and PayMongo's payment as its reference, paid online.
     */
    public function addPayment(Inquiry $inquiry, string $amount, ?int $recordedBy, CarbonInterface $receivedAt, ?string $reference = null, ?PaymentMethod $method = null): PaymentTransaction;

    /** Money returned to the client, as a `refund` transaction. */
    public function addRefund(Inquiry $inquiry, string $amount, ?int $recordedBy, CarbonInterface $refundedAt): PaymentTransaction;

    /** What has been paid so far, refunds taken off, in centavos. */
    public function paidCentavos(Inquiry $inquiry): int;

    /** The quote revision and quoted total of a new quotation. */
    public function recordQuote(Inquiry $inquiry, int $revision, string $quotedTotal): void;

    /** The total contract amount accounting bills when payment moves to awaiting. */
    public function recordContractTotal(Inquiry $inquiry, string $contractTotal): void;

    /** Marketing's decision on the inquiry, won or lost, and when it was made. */
    public function recordMarketingStatus(Inquiry $inquiry, LeadStatus $status, CarbonInterface $changedAt): void;

    /**
     * Whether this client has an inquiry still going. Only two things end one:
     * sales rejecting it, or logistics completing it. A status that has not
     * started yet is still going, and payment never ends an inquiry.
     */
    public function clientHasActive(User $client): bool;

    /**
     * How many of this client's inquiries are under the Quote list's Pending
     * or In progress tabs: neither closed nor cancelled.
     */
    public function countOpenForClient(User $client): int;

    /**
     * One page of this client's inquiries. The scope is the `$client` argument
     * and nothing else: it is never read from the filters.
     *
     * @param  string|null  $escapedSearch  Already escaped for a LIKE pattern.
     * @return LengthAwarePaginator<int, Inquiry>
     */
    public function paginateForClient(User $client, InquiryListFilters $filters, ?string $escapedSearch, int $perPage): LengthAwarePaginator;

    /**
     * Every one of this client's inquiries under the filters, newest first,
     * with only its id and when it was sent: what the Quotations page's list
     * of brands counts. The scope is the `$client` argument alone.
     *
     * @param  string|null  $escapedSearch  Already escaped for a LIKE pattern.
     * @return Collection<int, Inquiry>
     */
    public function listedForClient(User $client, InquiryListFilters $filters, ?string $escapedSearch): Collection;

    /**
     * The brands of each inquiry, in one query: the brand of each of its
     * stones, or, where it has no stones yet, each brand the client picked.
     * One row per inquiry and brand, each inquiry's in the brands' order. An
     * inquiry with neither has none.
     *
     * @param  list<int>  $inquiryIds
     * @return list<array{inquiry_id: int, slug: string, name: string}>
     */
    public function brandsFor(array $inquiryIds): array;

    /**
     * This client's own inquiries at one of `$statuses` (their display
     * status), newest first, with their service and their open installations
     * and deliveries: the orders the Schedule page may book for.
     *
     * @return Collection<int, Inquiry>
     */
    public function ordersForScheduling(User $client, InquiryStatus ...$statuses): Collection;

    /**
     * This client's own inquiry by its reference when it is at one of
     * `$statuses`, with its service, or null.
     */
    public function findOrderForScheduling(User $client, string $reference, InquiryStatus ...$statuses): ?Inquiry;

    /**
     * The distinct stones of each inquiry, in the order each was first picked, in
     * one query. Each stone carries the `inquiry_id` it belongs to.
     *
     * @param  list<int>  $inquiryIds
     * @return Collection<int, Stone>
     */
    public function distinctStonesFor(array $inquiryIds): Collection;

    /**
     * This client's inquiry by reference, locked until the transaction ends.
     * Null for a reference that is not theirs, so the two cases look the same.
     */
    public function findForClientByReferenceForUpdate(User $client, string $reference): ?Inquiry;

    /** Set one role status and when it changed. */
    /** Link every one of the lead's client's inquiries that has no lead yet to it. Returns how many. */
    public function linkUnlinkedToLead(Lead $lead): int;

    public function updateStatus(
        Inquiry $inquiry,
        InquiryStatusTrack $track,
        SalesStatus|PaymentStatus|ProcessStatus $status,
        CarbonInterface $changedAt,
    ): void;

    /**
     * @param  array<string, mixed>  $attributes  Its title and its site (InquiryService::siteColumns()).
     */
    public function updateDetails(Inquiry $inquiry, array $attributes): void;

    /**
     * Write one of the inquiry's projects: a new one when `$project` is null.
     *
     * @param  array{sort_order: int, name: string, service_id: int, application_id: ?int, brand_no_preference: bool, stone_advice_requested: bool, notes: ?string}  $attributes
     */
    public function saveProject(Inquiry $inquiry, ?InquiryProject $project, array $attributes): InquiryProject;

    /**
     * Remove the inquiry's projects other than `$keepIds`, with their stones,
     * answers and brands; their attachments are deleted with them.
     *
     * @param  list<int>  $keepIds
     * @return list<array{disk: string, path: string}> The deleted attachments, to remove from their disk.
     */
    public function deleteProjectsExcept(Inquiry $inquiry, array $keepIds): array;

    /**
     * Make these the project's brands, and no others.
     *
     * @param  list<int>  $brandIds
     */
    public function replaceBrands(InquiryProject $project, array $brandIds): void;

    /**
     * Replace the project's stone rows with these, in the order given; a NULL
     * answer is one its service does not ask.
     *
     * @param  list<array{stone_id: int, edge_profile_id: ?int, finish_id: ?int, quantity: ?int, slab_width: ?string, slab_length: ?string, slab_unit: ?SizeUnit, thickness: ?string, thickness_unit: ?ThicknessUnit, is_backlit: ?bool}>  $stones
     */
    public function replaceStones(InquiryProject $project, array $stones): void;

    /**
     * Replace the project's answers with these, one per question.
     *
     * @param  list<array{detail_field_id: int, text_value: ?string, number_value: ?string, option_id: ?int, boolean_value: ?bool}>  $answers
     */
    public function replaceDetailAnswers(InquiryProject $project, array $answers): void;

    /**
     * Delete the project's attachments other than `$keepIds`. Quotations, job
     * orders and receipts are the inquiry's, and staff's, and never touched.
     *
     * @param  list<int>  $keepIds
     * @return list<array{disk: string, path: string}> The deleted files, to remove from their disk.
     */
    public function deleteClientAttachmentsExcept(InquiryProject $project, array $keepIds): array;

    /**
     * This client's inquiry by reference with everything the details page shows:
     * its service and type, stones (with the edge and finish), files, the
     * schedule and the status history. Null for a reference that is not theirs.
     */
    public function findForClientByReferenceWithDetails(User $client, string $reference): ?Inquiry;

    /**
     * An inquiry this staff member reads (Inquiry::scopeVisibleTo()), by its
     * reference, with what the details page reads. Null for one they do not
     * read, the same as for one that does not exist.
     */
    public function findByReferenceWithDetails(User $viewer, string $reference): ?Inquiry;

    /**
     * One page of the inquiries `$user` reads (Inquiry::scopeVisibleTo()),
     * newest first, for the Inquiry list, with
     * each one's client record, contacts and account. `$escapedSearch`
     * matches the reference, the project name, the client's name and their
     * contacts.
     *
     * A pending inquiry (sales not started) is marketing's, seen from its lead
     * on the Leads page, so only the admin and the owner find it here.
     * Accounting and logistics find only a won inquiry (the client approved
     * the quotation): their work starts there.
     *
     * @return LengthAwarePaginator<int, Inquiry>
     */
    public function paginateForStaff(?string $escapedSearch, User $user, ?string $statusFilter, int $perPage, int $page): LengthAwarePaginator;
}
