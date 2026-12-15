<?php

namespace App\Repositories\Eloquent;

use App\Data\InquiryListFilters;
use App\Enums\DocumentType;
use App\Enums\InquiryStatus;
use App\Enums\InquiryStatusGroup;
use App\Enums\InquiryStatusTrack;
use App\Enums\LeadStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProcessStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Enums\ScheduleStatus;
use App\Models\Brand;
use App\Models\Inquiry;
use App\Models\InquiryCoordinatorAssignment;
use App\Models\InquiryFile;
use App\Models\InquiryHandler;
use App\Models\InquiryHandlerReassignment;
use App\Models\InquiryProject;
use App\Models\InquiryStatusHistory;
use App\Models\Lead;
use App\Models\PaymentTransaction;
use App\Models\Stone;
use App\Models\User;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Services\InquiryStatusRules;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EloquentInquiryRepository implements InquiryRepositoryInterface
{
    /** The Inquiry list's filter, the owner's only: quotations waiting for them. */
    public const AWAITING_MY_APPROVAL = 'awaiting_my_approval';

    public function nextReferenceNumber(): int
    {
        return (int) DB::selectOne("SELECT nextval('inquiry_reference_seq') AS number")->number;
    }

    public function create(array $attributes): Inquiry
    {
        return Inquiry::query()->create($attributes);
    }

    public function createStatusHistory(
        Inquiry $inquiry,
        InquiryStatusTrack $track,
        SalesStatus|PaymentStatus|ProcessStatus|null $from,
        SalesStatus|PaymentStatus|ProcessStatus $to,
        ?int $changedBy,
        CarbonInterface $changedAt,
        ?string $note = null,
    ): InquiryStatusHistory {
        return $inquiry->statusHistory()->create([
            'track' => $track,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'changed_by' => $changedBy,
            'note' => $note,
            'changed_at' => $changedAt,
        ]);
    }

    public function addFile(Inquiry $inquiry, array $attributes): InquiryFile
    {
        return $inquiry->files()->create($attributes);
    }

    public function findByReferenceForUpdate(string $reference): ?Inquiry
    {
        return Inquiry::query()->where('reference', $reference)->lockForUpdate()->first();
    }

    public function findVisibleByReferenceForUpdate(User $viewer, string $reference): ?Inquiry
    {
        return Inquiry::query()->visibleTo($viewer)->where('reference', $reference)->lockForUpdate()->first();
    }

    public function addHandlers(Inquiry $inquiry, array $userIds, int $assignedBy, CarbonInterface $assignedAt): void
    {
        InquiryHandler::query()->insertOrIgnore(array_map(fn (int $userId): array => [
            'inquiry_id' => $inquiry->id,
            'user_id' => $userId,
            'assigned_by' => $assignedBy,
            'assigned_at' => $assignedAt,
        ], $userIds));
    }

    public function assignCoordinator(Inquiry $inquiry, int $coordinatorId, int $assignedBy, CarbonInterface $assignedAt): void
    {
        $previous = $inquiry->coordinator_id;

        InquiryCoordinatorAssignment::query()->create([
            'inquiry_id' => $inquiry->id,
            'coordinator_id' => $coordinatorId,
            'previous_coordinator_id' => $previous,
            'assigned_by' => $assignedBy,
            'assigned_at' => $assignedAt,
        ]);

        $inquiry->forceFill(['coordinator_id' => $coordinatorId])->save();
        $inquiry->unsetRelation('coordinator');
    }

    public function replaceHandler(Inquiry $inquiry, Role $role, int $previousUserId, int $userId, int $assignedBy, CarbonInterface $assignedAt): void
    {
        // Out first: inquiry_handlers_guard allows one accounting and one logistics member.
        InquiryHandler::query()->where('inquiry_id', $inquiry->id)->where('user_id', $previousUserId)->delete();

        // A walk-in's sales member is its owner (inquiry_handlers_guard), so the owner changes first.
        if ($role === Role::Sales && $inquiry->owner_user_id === $previousUserId) {
            $inquiry->forceFill(['owner_user_id' => $userId])->save();
        }

        InquiryHandler::query()->insert([
            'inquiry_id' => $inquiry->id,
            'user_id' => $userId,
            'assigned_by' => $assignedBy,
            'assigned_at' => $assignedAt,
        ]);

        InquiryHandlerReassignment::query()->create([
            'inquiry_id' => $inquiry->id,
            'role' => $role,
            'previous_user_id' => $previousUserId,
            'user_id' => $userId,
            'assigned_by' => $assignedBy,
            'assigned_at' => $assignedAt,
        ]);

        $inquiry->unsetRelation('handlers');
    }

    public function addPayment(Inquiry $inquiry, string $amount, ?int $recordedBy, CarbonInterface $receivedAt, ?string $reference = null, ?PaymentMethod $method = null): PaymentTransaction
    {
        return PaymentTransaction::query()->create([
            'inquiry_id' => $inquiry->id,
            'kind' => 'payment',
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'recorded_by' => $recordedBy,
            'received_at' => $receivedAt,
            'created_at' => $receivedAt,
        ]);
    }

    public function addRefund(Inquiry $inquiry, string $amount, ?int $recordedBy, CarbonInterface $refundedAt): PaymentTransaction
    {
        return PaymentTransaction::query()->create([
            'inquiry_id' => $inquiry->id,
            'kind' => 'refund',
            'amount' => $amount,
            'recorded_by' => $recordedBy,
            'received_at' => $refundedAt,
            'created_at' => $refundedAt,
        ]);
    }

    public function paidCentavos(Inquiry $inquiry): int
    {
        $row = DB::selectOne(
            "SELECT COALESCE(SUM(CASE WHEN kind = 'refund' THEN -amount ELSE amount END), 0) * 100 AS centavos FROM payment_transactions WHERE inquiry_id = ?",
            [$inquiry->id],
        );

        return (int) round((float) $row->centavos);
    }

    public function recordQuote(Inquiry $inquiry, int $revision, string $quotedTotal): void
    {
        $inquiry->forceFill(['quote_revision' => $revision, 'quoted_total' => $quotedTotal])->save();
    }

    public function recordContractTotal(Inquiry $inquiry, string $contractTotal): void
    {
        $inquiry->forceFill(['contract_total' => $contractTotal])->save();
    }

    public function recordMarketingStatus(Inquiry $inquiry, LeadStatus $status, CarbonInterface $changedAt): void
    {
        $inquiry->forceFill(['marketing_status' => $status, 'marketing_status_changed_at' => $changedAt])->save();
    }

    public function updateDetails(Inquiry $inquiry, array $attributes): void
    {
        $inquiry->forceFill($attributes)->save();
    }

    public function saveProject(Inquiry $inquiry, ?InquiryProject $project, array $attributes): InquiryProject
    {
        if ($project === null) {
            return $inquiry->projects()->create($attributes);
        }

        $project->forceFill($attributes)->save();

        return $project;
    }

    public function deleteProjectsExcept(Inquiry $inquiry, array $keepIds): array
    {
        $removed = $inquiry->projects()->whereNotIn('id', $keepIds)->pluck('id');

        if ($removed->isEmpty()) {
            return [];
        }

        $attachments = fn () => $inquiry->files()->where('document_type', DocumentType::ClientAttachment)->whereIn('inquiry_project_id', $removed);
        $files = $attachments()->get(['id', 'disk', 'path']);

        $attachments()->delete();
        $inquiry->projects()->whereIn('id', $removed)->delete();
        $inquiry->unsetRelation('projects');

        return array_values($files->map(fn (InquiryFile $file): array => ['disk' => $file->disk, 'path' => $file->path])->all());
    }

    public function replaceBrands(InquiryProject $project, array $brandIds): void
    {
        $project->brands()->syncWithPivotValues($brandIds, ['inquiry_id' => $project->inquiry_id]);
    }

    public function replaceStones(InquiryProject $project, array $stones): void
    {
        $project->stones()->delete();

        foreach ($stones as $position => $stone) {
            $project->stones()->create([...$stone, 'inquiry_id' => $project->inquiry_id, 'sort_order' => $position]);
        }
    }

    public function replaceDetailAnswers(InquiryProject $project, array $answers): void
    {
        $project->detailAnswers()->delete();
        $project->detailAnswers()->createMany(array_map(fn (array $answer): array => [...$answer, 'inquiry_id' => $project->inquiry_id], $answers));
    }

    public function deleteClientAttachmentsExcept(InquiryProject $project, array $keepIds): array
    {
        $attachments = fn () => $project->attachments();

        $removed = $attachments()->whereNotIn('id', $keepIds)->get(['id', 'disk', 'path']);

        $attachments()->whereIn('id', $removed->pluck('id'))->delete();

        return array_values($removed->map(fn (InquiryFile $file): array => ['disk' => $file->disk, 'path' => $file->path])->all());
    }

    public function clientHasActive(User $client): bool
    {
        return Inquiry::query()
            ->where('client_id', $client->id)
            ->where(fn (Builder $query) => $query->whereNull('sales_status')->orWhere('sales_status', '!=', SalesStatus::Rejected))
            ->where(fn (Builder $query) => $query->whereNull('process_status')->orWhere('process_status', '!=', ProcessStatus::Completed))
            ->exists();
    }

    public function countOpenForClient(User $client): int
    {
        return Inquiry::query()
            ->whereBelongsTo($client, 'client')
            ->whereDisplayStatus(...InquiryStatusGroup::Pending->statuses(), ...InquiryStatusGroup::InProgress->statuses())
            ->count();
    }

    public function paginateForClient(User $client, InquiryListFilters $filters, ?string $escapedSearch, int $perPage): LengthAwarePaginator
    {
        $direction = $filters->sort === InquiryListFilters::SORT_OLDEST ? 'asc' : 'desc';

        return $this->filteredForClient($client, $filters, $escapedSearch)
            ->with(['projects:id,inquiry_id,sort_order,name,service_id,application_id', 'projects.service:id,slug,name', 'projects.application:id,slug,name'])
            ->withJobOrderFlag()
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate($perPage, page: $filters->page);
    }

    public function listedForClient(User $client, InquiryListFilters $filters, ?string $escapedSearch): Collection
    {
        return $this->filteredForClient($client, $filters, $escapedSearch)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'created_at']);
    }

    public function brandsFor(array $inquiryIds): array
    {
        if ($inquiryIds === []) {
            return [];
        }

        $fromStones = DB::table('inquiry_stones as ist')
            ->join('stones', 'stones.id', '=', 'ist.stone_id')
            ->whereIn('ist.inquiry_id', $inquiryIds)
            ->select(['ist.inquiry_id', 'stones.brand_id']);
        // A project's picked brands count while that project has no stones.
        $picked = DB::table('inquiry_brands as ib')
            ->whereIn('ib.inquiry_id', $inquiryIds)
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('inquiry_stones')->whereColumn('inquiry_stones.inquiry_project_id', 'ib.inquiry_project_id'))
            ->select(['ib.inquiry_id', 'ib.brand_id']);

        $brands = Brand::query()
            ->joinSub($fromStones->union($picked), 'pairs', 'pairs.brand_id', '=', 'brands.id')
            ->orderBy('pairs.inquiry_id')
            ->orderBy('brands.sort_order')
            ->orderBy('brands.id')
            ->get(['pairs.inquiry_id', 'brands.slug', 'brands.name']);

        return array_values($brands->map(fn (Brand $brand): array => [
            'inquiry_id' => (int) $brand->getAttribute('inquiry_id'),
            'slug' => $brand->slug,
            'name' => $brand->name,
        ])->all());
    }

    /**
     * This client's inquiries under the filters: tab, status, search and
     * brand. An inquiry is under the brand of each of its stones (a deleted
     * stone's too, as the inquiry still names it), and of each brand picked
     * for a project with no stones yet; under NO_BRAND with neither.
     *
     * @return Builder<Inquiry>
     */
    private function filteredForClient(User $client, InquiryListFilters $filters, ?string $escapedSearch): Builder
    {
        $hasStones = fn (QueryBuilder $query) => $query->from('inquiry_stones')->whereColumn('inquiry_stones.inquiry_id', 'inquiries.id');
        // A brand picked for a project that has no stones.
        $pickedFor = fn (QueryBuilder $picked) => $picked
            ->from('inquiry_brands')
            ->whereColumn('inquiry_brands.inquiry_id', 'inquiries.id')
            ->whereNotExists(fn (QueryBuilder $stones) => $stones->from('inquiry_stones')->whereColumn('inquiry_stones.inquiry_project_id', 'inquiry_brands.inquiry_project_id'));

        return Inquiry::query()
            ->whereBelongsTo($client, 'client')
            ->when($filters->status !== null, fn (Builder $query) => $query->inStatusGroup($filters->status))
            ->when($filters->tab !== null, fn (Builder $query) => $query->whereDisplayStatus(...$filters->tab->statuses()))
            ->when($escapedSearch !== null, function (Builder $query) use ($escapedSearch): void {
                $pattern = "%{$escapedSearch}%";

                $query->where(function (Builder $query) use ($pattern): void {
                    $query->where('reference', 'ILIKE', $pattern)
                        ->orWhereHas('projects', fn (Builder $project) => $project->where('name', 'ILIKE', $pattern))
                        ->orWhereHas('stones.stone', fn (Builder $stone) => $stone->where('name', 'ILIKE', $pattern));
                });
            })
            ->when($filters->brand === InquiryListFilters::NO_BRAND, fn (Builder $query) => $query
                ->whereNotExists($hasStones)
                ->whereNotExists(fn (QueryBuilder $picked) => $picked->from('inquiry_brands')->whereColumn('inquiry_brands.inquiry_id', 'inquiries.id')))
            ->when($filters->brand !== null && $filters->brand !== InquiryListFilters::NO_BRAND, fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->whereExists(fn (QueryBuilder $stones) => $stones
                        ->from('inquiry_stones')
                        ->join('stones', 'stones.id', '=', 'inquiry_stones.stone_id')
                        ->join('brands', 'brands.id', '=', 'stones.brand_id')
                        ->whereColumn('inquiry_stones.inquiry_id', 'inquiries.id')
                        ->where('brands.slug', $filters->brand))
                    ->orWhereExists(fn (QueryBuilder $picked) => $pickedFor($picked)
                        ->join('brands', 'brands.id', '=', 'inquiry_brands.brand_id')
                        ->where('brands.slug', $filters->brand))));
    }

    public function ordersForScheduling(User $client, InquiryStatus ...$statuses): Collection
    {
        return Inquiry::query()
            ->whereBelongsTo($client, 'client')
            ->whereDisplayStatus(...$statuses)
            ->with([
                'projects:id,inquiry_id,sort_order,service_id,application_id',
                'projects.service:id,name,fulfillment',
                'projects.application:id,name',
                'orderSchedules' => fn ($query) => $query
                    ->select(['id', 'order_id', 'kind', 'status'])
                    ->whereIn('status', ScheduleStatus::open()),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function findOrderForScheduling(User $client, string $reference, InquiryStatus ...$statuses): ?Inquiry
    {
        return Inquiry::query()
            ->whereBelongsTo($client, 'client')
            ->where('reference', $reference)
            ->whereDisplayStatus(...$statuses)
            ->with(['projects:id,inquiry_id,sort_order,service_id', 'projects.service:id,name,fulfillment'])
            ->first();
    }

    public function distinctStonesFor(array $inquiryIds): Collection
    {
        if ($inquiryIds === []) {
            return new Collection;
        }

        return Stone::query()
            ->join('inquiry_stones as ist', 'ist.stone_id', '=', 'stones.id')
            ->whereIn('ist.inquiry_id', $inquiryIds)
            ->groupBy('stones.id', 'ist.inquiry_id')
            ->select(['stones.id', 'stones.slug', 'stones.name', 'stones.thumbnail_path', 'ist.inquiry_id'])
            ->selectRaw('MIN(ist.sort_order) as first_position')
            ->orderBy('ist.inquiry_id')
            ->orderBy('first_position')
            ->orderBy('stones.id')
            ->get();
    }

    public function findForClientByReferenceForUpdate(User $client, string $reference): ?Inquiry
    {
        return Inquiry::query()
            ->whereBelongsTo($client, 'client')
            ->where('reference', $reference)
            ->lockForUpdate()
            ->first();
    }

    public function linkUnlinkedToLead(Lead $lead): int
    {
        return Inquiry::query()
            ->where('client_id', $lead->client_id)
            ->whereNull('lead_id')
            ->update(['lead_id' => $lead->id, 'updated_at' => now()]);
    }

    public function updateStatus(
        Inquiry $inquiry,
        InquiryStatusTrack $track,
        SalesStatus|PaymentStatus|ProcessStatus $status,
        CarbonInterface $changedAt,
    ): void {
        $column = $track->column();

        $inquiry->forceFill([
            $column => $status,
            "{$column}_changed_at" => $changedAt,
            // Completed is final, so this is set once.
            ...($status === ProcessStatus::Completed ? ['completed_at' => $changedAt] : []),
        ])->save();
    }

    public function findForClientByReferenceWithDetails(User $client, string $reference): ?Inquiry
    {
        return $this->withDetails(Inquiry::query()->whereBelongsTo($client, 'client'))
            ->where('reference', $reference)
            ->first();
    }

    public function findByReferenceWithDetails(User $viewer, string $reference): ?Inquiry
    {
        return $this->withDetails(Inquiry::query()->visibleTo($viewer))
            ->where('reference', $reference)
            ->first();
    }

    public function paginateForStaff(?string $escapedSearch, User $user, ?string $statusFilter, int $perPage, int $page): LengthAwarePaginator
    {
        $role = $user->primaryRole();
        $seesPending = InquiryStatusRules::seesPending($user);

        return Inquiry::query()
            ->visibleTo($user)
            ->when(! $seesPending, fn (Builder $query) => $query->whereNot(fn (Builder $query) => $query->whereDisplayStatus(InquiryStatus::Pending)))
            // Accounting has the approved ones, and keeps those it refunded in full, which that cancelled.
            ->when($role === Role::Accounting, fn (Builder $query) => $query->atAccountingStage())
            // Logistics receives an inquiry once its first payment has started logistics.
            ->when($role === Role::Logistics, fn (Builder $query) => $query->atLogisticsStage())
            ->when($statusFilter !== null && $statusFilter !== 'all', function (Builder $query) use ($role, $statusFilter, $user): void {
                // Accounting and logistics filter by their own status; everyone
                // else by the inquiry's. An unknown value is no filter.
                if ($statusFilter === self::AWAITING_MY_APPROVAL && $role === Role::Owner) {
                    $query->awaitingApprovalBy($user);
                } elseif ($role === Role::Accounting) {
                    $query->where('payment_status', $statusFilter);
                } elseif ($role === Role::Logistics) {
                    $query->where('process_status', $statusFilter);
                } elseif (($status = InquiryStatus::tryFrom($statusFilter)) !== null) {
                    $query->whereDisplayStatus($status);
                }
            })
            ->when($escapedSearch !== null, function (Builder $query) use ($escapedSearch): void {
                $pattern = "%{$escapedSearch}%";

                $query->where(function (Builder $query) use ($pattern): void {
                    $query->where('reference', 'ILIKE', $pattern)
                        ->orWhereHas('projects', fn (Builder $project) => $project->where('name', 'ILIKE', $pattern))
                        ->orWhereHas('clientRecord', fn (Builder $client) => $client->where('full_name', 'ILIKE', $pattern)
                            ->orWhereHas('contacts', fn (Builder $contact) => $contact->where('value', 'ILIKE', $pattern)))
                        ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'ILIKE', $pattern)
                            ->orWhere('email', 'ILIKE', $pattern));
                });
            })
            ->with([
                'clientRecord:id,kind,user_id,full_name',
                'clientRecord.contacts:id,client_id,kind,value',
                'client:id,name,email',
                'client.profile:user_id,phone',
                'schedule:id,inquiry_id,arrival_at',
                // What InquiryPolicy reads of each row (Inquiry::isVisibleTo()), so it asks nothing more.
                'lead:id,marketing_user_id',
                'handlers:inquiry_id,user_id',
                'coordinator:id,name',
                // Whether a quotation waits for the owner (InquiryStatusRules::targetsFor()).
                'pendingQuotationApproval:id,inquiry_id,approver_id',
                'latestQuotationLetter:quotation_letters.id,quotation_letters.inquiry_id,quotation_letters.owner_id,quotation_letters.updated_at',
            ])
            ->withJobOrderFlag()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, page: $page);
    }

    /**
     * What the details and edit pages read of an inquiry.
     *
     * @param  Builder<Inquiry>  $query
     * @return Builder<Inquiry>
     */
    private function withDetails(Builder $query): Builder
    {
        return $query
            ->with([
                'projects.service.serviceType',
                'projects.service.features',
                'projects.service.stoneTypes:stone_types.id,stone_types.slug',
                'projects.service.detailFields.options.services:services.id',
                // The edit page lists them as the service's third dropdown (InquiryServiceResource).
                'projects.service.applications.features',
                'projects.service.applications.stoneTypes:stone_types.id,stone_types.slug',
                'projects.service.applications.detailFields.options.services:services.id',
                'projects.application.detailFields',
                'projects.detailAnswers.detailField',
                'projects.detailAnswers.option',
                'projects.brands:id,slug,name,logo_path,sort_order',
                'schedule:id,inquiry_id,arrival_at,status',
                'projects.stones.stone' => fn ($stone) => $stone->withTrashed(),
                'projects.stones.stone.type' => fn ($type) => $type->withTrashed(),
                'projects.stones.stone.brand',
                // heldStones' cards list each stone's slabs, as the Inquire page's do,
                // and the details page tells a standard slab from a custom one.
                'projects.stones.stone.variants.size',
                'projects.stones.stone.variants.thickness',
                'projects.stones.edgeProfile',
                'projects.stones.finish',
                'projects.attachments',
                'files' => fn ($files) => $files->orderBy('id'),
                // Who made each change, which staff read beside it (InquiryDetailsResource::history()).
                'statusHistory.changedBy:id,name',
                'statusHistory.changedBy.roles',
                'paymentTransactions',
                'lead:id,reference,marketing_user_id',
                'handlers:inquiry_id,user_id,assigned_at',
                'handlers.user:id,name',
                'handlers.user.roles',
                'coordinator:id,name',
                // The activity log's coordinator entries (InquiryDetailsResource::history()).
                'coordinatorAssignments.coordinator:id,name',
                'coordinatorAssignments.assignedBy:id,name',
                'coordinatorAssignments.assignedBy.roles',
                // The activity log's staff reassignment entries.
                'handlerReassignments.previousUser:id,name',
                'handlerReassignments.user:id,name',
                'handlerReassignments.assignedBy:id,name',
                'handlerReassignments.assignedBy.roles',
                // The quotations submitted for the owner's approval: staff's panel and activity entries.
                'quotationApprovals.requestedBy:id,name',
                'quotationApprovals.requestedBy.roles',
                'quotationApprovals.decidedBy:id,name',
                'quotationApprovals.approver:id,name',
                'quotationApprovals.decidedBy.roles',
            ]);
    }
}
