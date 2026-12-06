<?php

namespace App\Services;

use App\Enums\ConversationMemberRole;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Events\Message\GroupCreated;
use App\Models\Inquiry;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Repositories\Contracts\ConversationMemberRepositoryInterface;
use App\Repositories\Contracts\ConversationRepositoryInterface;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Services\Notification\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A closed inquiry's service coordinator: its after-sales contact, who owns
 * the client's concerns (back jobs) once logistics has completed the project.
 *
 * Logistics picks one when it closes the inquiry (InquiryStatusUpdateService),
 * or later, from the Inquiry list, for an inquiry closed without one (closed
 * before coordinators existed). The owner and the admin may change it.
 *
 * Being the coordinator puts them in the inquiry's group chat as a member who
 * may chat, without an `inquiry_handlers` row: they read the chat as its
 * coordinator (StaffVisibility::$coordinatedInquiries), and are not listed
 * among the staff who handled the project. A change takes the old one out of
 * the chat, and hands its open back jobs to the new one. An inquiry whose
 * chat is made later takes its coordinator then (GroupConversationService).
 *
 * Has to run inside a transaction, with the inquiry's row locked.
 */
class CoordinatorService
{
    public const NONE_YET = 'There are no service coordinator accounts yet. Ask an admin to create one.';

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly ConversationRepositoryInterface $conversations,
        public readonly ConversationMemberRepositoryInterface $members,
        public readonly NotificationService $notifications,
        public readonly BackJobRepositoryInterface $backJobs,
    ) {}

    /**
     * The coordinators an inquiry may be given: active, unarchived staff
     * holding the service_coordinator role, by name.
     *
     * @return Collection<int, User>
     */
    public function options(): Collection
    {
        return $this->active()->orderBy('name')->get(['users.id', 'users.name']);
    }

    /**
     * The coordinator picked, checked: one of options().
     *
     * @throws ValidationException When none was picked, or not an active coordinator.
     */
    public function pick(?int $coordinatorId): User
    {
        if (! $this->active()->exists()) {
            throw ValidationException::withMessages(['coordinatorId' => self::NONE_YET]);
        }

        $coordinator = $coordinatorId === null ? null : $this->active()->whereKey($coordinatorId)->first();

        return $coordinator ?? throw ValidationException::withMessages(['coordinatorId' => 'Choose the service coordinator who will look after this client.']);
    }

    /**
     * From the Inquiry list: give a closed inquiry its coordinator, or change
     * it. Whoever may assign one (InquiryPolicy::assignCoordinator()) may give
     * one to an inquiry that has none; only the owner and the admin may change
     * one already there (InquiryPolicy::changeCoordinator()).
     *
     * @throws ModelNotFoundException When `$by` does not read the inquiry.
     * @throws ValidationException When the inquiry is not closed, or the pick is refused.
     */
    public function assignByReference(User $by, string $reference, ?int $coordinatorId): User
    {
        $inquiry = $this->inquiries->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

        Gate::forUser($by)->authorize('assignCoordinator', $inquiry);

        if (! $inquiry->isClosed()) {
            throw ValidationException::withMessages(['coordinatorId' => "{$inquiry->reference} is not closed yet. Its coordinator is picked when logistics closes it."]);
        }

        if ($inquiry->coordinator_id !== null && Gate::forUser($by)->denies('changeCoordinator', $inquiry)) {
            throw ValidationException::withMessages(['coordinatorId' => "{$inquiry->reference} already has a service coordinator. Only the owner or an admin can change it."]);
        }

        $coordinator = $this->pick($coordinatorId);

        if ($coordinator->id === $inquiry->coordinator_id) {
            throw ValidationException::withMessages(['coordinatorId' => "{$coordinator->name} is already {$inquiry->reference}'s service coordinator."]);
        }

        $this->assign($inquiry, $coordinator, $by);

        return $coordinator;
    }

    /**
     * Make `$coordinator` the closed inquiry's coordinator, by `$by`: record
     * it, move the group chat's membership from the old one (if any) to them,
     * and tell them. The caller has checked who may and that `$coordinator`
     * is one (pick()).
     */
    public function assign(Inquiry $inquiry, User $coordinator, User $by): void
    {
        $previous = $inquiry->coordinator_id;

        $this->inquiries->assignCoordinator($inquiry, $coordinator->id, $by->id, Date::now());

        // The new coordinator owns its open back jobs too; finished ones keep who had them.
        if ($previous !== null) {
            $this->backJobs->reassignOpen($inquiry, $coordinator->id, $by->id, Date::now());
        }

        $conversation = $this->conversations->groupForInquiry($inquiry->id);

        if ($conversation !== null) {
            if ($previous !== null) {
                $this->members->delete($conversation->id, $previous);
            }

            $this->members->upsert($conversation->id, $coordinator->id, ConversationMemberRole::Member);

            event(new GroupCreated($conversation->id, [$coordinator->id]));
        }

        if ($coordinator->id !== $by->id) {
            $this->notifications->send([$coordinator], NotificationType::Inquiry, $inquiry->id, "{$by->name} made you the service coordinator of {$inquiry->reference}.");
        }
    }

    /**
     * Active, unarchived staff holding the service_coordinator role.
     *
     * @return Builder<User>
     */
    private function active(): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $role) => $role->where('name', Role::ServiceCoordinator->value))
            ->whereDoesntHave('roles', fn (Builder $role) => $role->where('name', Role::Client->value))
            ->where('is_active', true)
            ->whereNull('archived_at');
    }
}
