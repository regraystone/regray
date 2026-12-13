<?php

namespace App\Models;

use App\Enums\BackJobProcessStatus;
use App\Enums\BackJobScheduleStatus;
use App\Enums\BackJobScope;
use App\Enums\BackJobStatus;
use App\Enums\BackJobStatusGroup;
use App\Enums\PaymentStatus;
use App\Enums\QuotationApprovalStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Services\BackJobStatusCalculator;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A back job: one after-sales concern of a closed inquiry's client, owned by
 * the inquiry's service coordinator. In scope it goes straight to logistics;
 * out of scope it is quoted and paid for first. Logistics proposes a visit,
 * the coordinator approves it, and logistics works it to completed.
 *
 * Whether a move is allowed is BackJobStatusRules's; the status it is shown
 * at, BackJobStatusCalculator's.
 *
 * @property int $id
 * @property string $reference
 * @property int $inquiry_id
 * @property string $title
 * @property string $concern
 * @property BackJobScope|null $scope Null until the inquiry's sales handler decides it.
 * @property int|null $scope_decided_by
 * @property Carbon|null $scope_decided_at
 * @property string|null $scope_note
 * @property SalesStatus|null $sales_status Out of scope only: quoted, revision, won or rejected.
 * @property Carbon|null $sales_status_changed_at
 * @property PaymentStatus|null $payment_status Once won: awaiting, partial or fully_paid.
 * @property Carbon|null $payment_status_changed_at
 * @property BackJobProcessStatus|null $process_status Logistics', once a visit is approved.
 * @property Carbon|null $process_status_changed_at
 * @property string|null $quoted_total
 * @property int|null $quote_revision
 * @property string|null $contract_total
 * @property int $coordinator_id
 * @property Carbon|null $handed_off_at When the coordinator gave it to logistics.
 * @property int|null $handed_off_by
 * @property int|null $logistics_id Whoever in logistics proposed its first visit.
 * @property int|null $created_by
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read BackJobStatus $status
 */
#[Fillable(['reference', 'inquiry_id', 'title', 'concern', 'coordinator_id', 'created_by'])]
class BackJob extends Model
{
    public const REFERENCE_PREFIX = 'BJ-';

    protected function casts(): array
    {
        return [
            'scope' => BackJobScope::class,
            'scope_decided_at' => 'datetime',
            'sales_status' => SalesStatus::class,
            'sales_status_changed_at' => 'datetime',
            'payment_status' => PaymentStatus::class,
            'payment_status_changed_at' => 'datetime',
            'process_status' => BackJobProcessStatus::class,
            'process_status_changed_at' => 'datetime',
            'quoted_total' => 'decimal:2',
            'contract_total' => 'decimal:2',
            'handed_off_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * The status it is shown at: the `display_status` a list selected
     * (withDisplayStatus()), or worked out from its schedules (loaded when
     * they are not). Never cached, so a move made in memory shows at once.
     *
     * @return Attribute<BackJobStatus, never>
     */
    protected function status(): Attribute
    {
        return Attribute::get(function (): BackJobStatus {
            $calculated = $this->attributes['display_status'] ?? null;

            if (is_string($calculated) && ! $this->isDirty()) {
                return BackJobStatus::from($calculated);
            }

            return BackJobStatusCalculator::calculate(
                $this->cancelled_at !== null,
                $this->scope,
                $this->sales_status,
                $this->payment_status,
                $this->process_status,
                $this->handed_off_at !== null,
                $this->scheduleState(),
            );
        });
    }

    /** Where its schedules stand (BackJobStatusCalculator::scheduleState()). */
    public function scheduleState(): ?BackJobScheduleStatus
    {
        return BackJobStatusCalculator::scheduleState(
            // The whole rows: proposedSchedule() and approvedSchedule() share this relation.
            $this->loadMissing('schedules')->schedules->map(fn (BackJobSchedule $schedule): BackJobScheduleStatus => $schedule->status),
        );
    }

    /** The visit waiting for the coordinator, if any. */
    public function proposedSchedule(): ?BackJobSchedule
    {
        return $this->loadMissing('schedules')->schedules->first(fn (BackJobSchedule $schedule): bool => $schedule->status === BackJobScheduleStatus::Proposed);
    }

    /** The approved visit, if any. */
    public function approvedSchedule(): ?BackJobSchedule
    {
        return $this->loadMissing('schedules')->schedules->first(fn (BackJobSchedule $schedule): bool => $schedule->status === BackJobScheduleStatus::Approved);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isHandedOff(): bool
    {
        return $this->handed_off_at !== null;
    }

    /** Whether it is over: completed, declined by the client, or cancelled. */
    public function isFinished(): bool
    {
        return $this->status->isFinished();
    }

    /**
     * Select the display status as `display_status`, calculated in the database by the same rules.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withDisplayStatus(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($this->qualifyColumn('*'));
        }

        $query->selectRaw('('.BackJobStatusCalculator::SQL.') AS display_status');
    }

    /**
     * Only back jobs shown at one of these statuses.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function whereDisplayStatus(Builder $query, BackJobStatus ...$statuses): void
    {
        $query->whereIn(
            DB::raw('('.BackJobStatusCalculator::SQL.')'),
            array_map(fn (BackJobStatus $status): string => $status->value, $statuses),
        );
    }

    /**
     * Only back jobs under this Backlog tab.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inStatusGroup(Builder $query, BackJobStatusGroup $group): void
    {
        $query->whereDisplayStatus(...$group->statuses());
    }

    /**
     * Only back jobs not yet over: not cancelled, declined or completed.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('cancelled_at'))
            ->where(fn (Builder $query) => $query->whereNull($this->qualifyColumn('sales_status'))->orWhere($this->qualifyColumn('sales_status'), '!=', SalesStatus::Rejected->value))
            ->whereNull($this->qualifyColumn('completed_at'));
    }

    /**
     * The statuses at which a back job waits on this staff member's role, or
     * null for a role that never has one waiting (the owner, the inspector,
     * the admin): the Backlog's "Needs my action" tab.
     *
     * @return list<BackJobStatus>|null
     */
    public static function waitingStatusesFor(User $user): ?array
    {
        return match ($user->primaryRole()) {
            Role::ServiceCoordinator => [BackJobStatus::ForLogistics, BackJobStatus::ScheduleProposed],
            Role::Sales => [BackJobStatus::AwaitingScope, BackJobStatus::ForQuotation, BackJobStatus::Quoted, BackJobStatus::Revision],
            Role::Accounting => [BackJobStatus::AwaitingPayment],
            Role::Logistics => [BackJobStatus::WithLogistics, BackJobStatus::ScheduleRejected, BackJobStatus::Scheduled, BackJobStatus::InProgress, BackJobStatus::OnHold, BackJobStatus::Delayed],
            default => null,
        };
    }

    /**
     * Only the back jobs waiting on this staff member: at a status their role
     * acts on (waitingStatusesFor()), and for the coordinator and sales, only
     * their own (the back job's coordinator, the inquiry's sales handler).
     * Sales is not waited on while its quotation waits for the owner.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function waitingOn(Builder $query, User $user): void
    {
        $statuses = self::waitingStatusesFor($user);

        if ($statuses === null) {
            $query->whereRaw('false');

            return;
        }

        $query->whereDisplayStatus(...$statuses)
            ->when($user->primaryRole() === Role::ServiceCoordinator, fn (Builder $query) => $query->where($this->qualifyColumn('coordinator_id'), $user->id))
            ->when($user->primaryRole() === Role::Sales, fn (Builder $query) => $query
                ->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->salesHandledBy($user))
                // A quotation sent to the owner waits on them, not on sales.
                ->whereDoesntHave('pendingQuotationApproval'));
    }

    /**
     * Only the back jobs this staff member reads: those whose inquiry they
     * read (Inquiry::scopeVisibleTo()), and for accounting only the out of
     * scope ones, the only ones with money to collect
     * (seesOnlyOutOfScope()). As isVisibleTo().
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->whereHas('inquiry', fn (Builder $inquiry) => $inquiry->visibleTo($user))
            ->when(self::seesOnlyOutOfScope($user), fn (Builder $query) => $query->where($this->qualifyColumn('scope'), BackJobScope::OutOfScope->value));
    }

    /** Whether this staff member reads this back job, as scopeVisibleTo(). */
    public function isVisibleTo(User $user): bool
    {
        return $this->inquiry->isVisibleTo($user)
            && (! self::seesOnlyOutOfScope($user) || $this->scope === BackJobScope::OutOfScope);
    }

    /**
     * Accounting reads only the out-of-scope back jobs: quoted, billed and
     * paid. Covered (in scope) work, and one not decided yet, is not theirs.
     */
    public static function seesOnlyOutOfScope(User $user): bool
    {
        return $user->primaryRole() === Role::Accounting;
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function logistics(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logistics_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function scopeDecidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scope_decided_by');
    }

    /**
     * Every quotation sales has submitted for the owner's approval, newest last.
     *
     * @return HasMany<QuotationApproval, $this>
     */
    public function quotationApprovals(): HasMany
    {
        return $this->hasMany(QuotationApproval::class)->orderBy('requested_at')->orderBy('id');
    }

    /**
     * The quotation waiting for the owner's approval, if any: at most one.
     *
     * @return HasOne<QuotationApproval, $this>
     */
    public function pendingQuotationApproval(): HasOne
    {
        return $this->hasOne(QuotationApproval::class)->where('status', QuotationApprovalStatus::Pending->value);
    }

    /**
     * Each back job with a quotation waiting for `$owner`: the owner sales
     * named, or any owner when it named none (the Awaiting my approval
     * filter).
     *
     * @param  Builder<static>  $query
     */
    public function scopeAwaitingApprovalBy(Builder $query, User $owner): void
    {
        $query->whereHas('pendingQuotationApproval', fn (Builder $approval) => $approval
            ->where(fn (Builder $asked) => $asked->where('approver_id', $owner->id)->orWhereNull('approver_id')));
    }

    /** Whether a quotation waits for the owner's approval; reads the relation when a list loaded it. */
    public function awaitingQuotationApproval(): bool
    {
        if ($this->relationLoaded('pendingQuotationApproval')) {
            return $this->pendingQuotationApproval !== null;
        }

        return $this->exists && $this->pendingQuotationApproval()->exists();
    }

    /**
     * Its visits, first proposed first.
     *
     * @return HasMany<BackJobSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(BackJobSchedule::class)->orderBy('proposed_at')->orderBy('id');
    }

    /**
     * The approved visit, for a list that eager loads it.
     *
     * @return HasOne<BackJobSchedule, $this>
     */
    public function approvedVisit(): HasOne
    {
        return $this->hasOne(BackJobSchedule::class)->where('status', BackJobScheduleStatus::Approved);
    }

    /**
     * Its activity log, oldest first.
     *
     * @return HasMany<BackJobStatusHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(BackJobStatusHistory::class)->orderBy('changed_at')->orderBy('id');
    }

    /** @return HasMany<BackJobFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(BackJobFile::class);
    }

    /** @return HasMany<BackJobPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(BackJobPayment::class)->orderBy('received_at')->orderBy('id');
    }
}
