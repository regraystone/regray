<?php

namespace App\Services;

use App\Enums\ConversationMemberRole;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Events\Message\GroupCreated;
use App\Events\Message\GroupMemberRemoved;
use App\Models\Inquiry;
use App\Models\InquiryHandler;
use App\Models\User;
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
 * The admin replacing a member of an inquiry's assigned staff (sales,
 * technical, accounting or logistics) with another active staff member of the
 * same role (InquiryPolicy::reassignStaff()).
 *
 * The handler row moves from one to the other and the change is recorded
 * (`inquiry_handler_reassignments`), so the new one reads and works the
 * inquiry as its staff and the old one stops, unless something else still
 * lets them read it. Its details, statuses, files and history stay as they
 * are.
 *
 * When the inquiry has a group chat, the new one joins it as a member, and the
 * old one leaves it unless they still read the inquiry another way (they
 * opened it, or are its coordinator): an inquiry's chat is read by whoever
 * reads the inquiry (ConversationPolicy::view()), so leaving takes the chat
 * and sending in it away at once. Its messages and files stay. An inquiry with
 * no group chat gets none.
 *
 * Has to run inside a transaction: reassign() locks the inquiry's row.
 */
class InquiryStaffReassignService
{
    /**
     * The parts the admin may reassign, in the order inquiry_handler_stage()
     * reads a person's roles: the first of these a person holds is their part.
     */
    public const ROLES = [Role::Sales, Role::Technical, Role::Accounting, Role::Logistics];

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly ConversationRepositoryInterface $conversations,
        public readonly ConversationMemberRepositoryInterface $members,
        public readonly NotificationService $notifications,
    ) {}

    /**
     * The part a person plays among an inquiry's staff: the first of ROLES they
     * hold, as the database decides it (inquiry_handler_stage()).
     */
    public static function partOf(User $user): ?Role
    {
        foreach (self::ROLES as $role) {
            if ($user->hasRole($role->value)) {
                return $role;
            }
        }

        return null;
    }

    /**
     * For the admin on the inquiry's page: each assigned staff member with
     * their part, and whom they may be replaced with (candidates(), less
     * anyone already on its staff).
     *
     * @return list<array{userId: int, name: string, role: string, roleLabel: string|null, options: list<array{id: int, name: string}>}>
     */
    public function forPage(Inquiry $inquiry): array
    {
        $handlers = $inquiry->handlers()->with('user.roles')->orderBy('assigned_at')->get();
        $assigned = $handlers->pluck('user_id')->all();
        $options = [];

        return array_values($handlers
            ->map(function (InquiryHandler $handler) use ($assigned, &$options): ?array {
                $role = self::partOf($handler->user);

                if ($role === null) {
                    return null;
                }

                $options[$role->value] ??= $this->candidates($role);

                return [
                    'userId' => $handler->user_id,
                    'name' => $handler->user->name,
                    'role' => $role->value,
                    'roleLabel' => $role->label(),
                    'options' => array_values($options[$role->value]
                        ->reject(fn (User $user): bool => in_array($user->id, $assigned, true))
                        ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
                        ->all()),
                ];
            })
            ->filter()
            ->all());
    }

    /**
     * Who may take `$role`'s part: active, unarchived staff whose part it is
     * (partOf()), by name.
     *
     * @return Collection<int, User>
     */
    public function candidates(Role $role): Collection
    {
        return User::query()
            ->whereHas('roles', fn (Builder $query) => $query->where('name', $role->value))
            ->whereDoesntHave('roles', fn (Builder $query) => $query->where('name', Role::Client->value))
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->with('roles')
            ->orderBy('name')
            ->get(['users.id', 'users.name'])
            ->filter(fn (User $user): bool => self::partOf($user) === $role)
            ->values();
    }

    /**
     * Replace `$fromUserId` on the inquiry's staff with `$toUserId`, by `$by`.
     *
     * @return array{from: User, to: User, role: Role}
     *
     * @throws ModelNotFoundException When the inquiry does not exist (or `$by` does not read it).
     * @throws ValidationException When `$fromUserId` is not on its staff, or `$toUserId` may not take their part.
     */
    public function reassign(User $by, string $reference, int $fromUserId, int $toUserId): array
    {
        $inquiry = $this->inquiries->findVisibleByReferenceForUpdate($by, $reference)
            ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

        Gate::forUser($by)->authorize('reassignStaff', $inquiry);

        $handler = $inquiry->handlers()->with('user.roles')->where('user_id', $fromUserId)->first();
        $role = $handler === null ? null : self::partOf($handler->user);

        if ($handler === null || $role === null) {
            throw ValidationException::withMessages(['fromUserId' => "That person is not on {$inquiry->reference}'s assigned staff."]);
        }

        $from = $handler->user;
        $to = $this->candidates($role)->firstWhere('id', $toUserId);

        if ($to === null) {
            throw ValidationException::withMessages(['toUserId' => "Choose an active {$role->label()} to take {$from->name}'s place."]);
        }

        if ($inquiry->handlers()->where('user_id', $to->id)->exists()) {
            throw ValidationException::withMessages(['toUserId' => "{$to->name} is already on {$inquiry->reference}'s assigned staff."]);
        }

        $this->inquiries->replaceHandler($inquiry, $role, $from->id, $to->id, $by->id, Date::now());
        $this->moveChat($inquiry, $from, $to);
        $this->tell($inquiry, $role, $from, $to, $by);

        return ['from' => $from, 'to' => $to, 'role' => $role];
    }

    /**
     * The inquiry's group chat, if it has one: the new one joins as a member;
     * the old one leaves unless they still read the inquiry another way.
     */
    private function moveChat(Inquiry $inquiry, User $from, User $to): void
    {
        $conversation = $this->conversations->groupForInquiry($inquiry->id);

        if ($conversation === null) {
            return;
        }

        $this->members->upsert($conversation->id, $to->id, ConversationMemberRole::Member);
        event(new GroupCreated($conversation->id, [$to->id]));

        $stillReads = $inquiry->fresh()?->isVisibleTo($from, withTeam: false) ?? false;

        if (! $stillReads && $this->members->find($conversation->id, $from->id) !== null) {
            $this->members->delete($conversation->id, $from->id);
            event(new GroupMemberRemoved($conversation->id, $from->id));
        }
    }

    private function tell(Inquiry $inquiry, Role $role, User $from, User $to, User $by): void
    {
        $this->notifications->send([$to], NotificationType::Inquiry, $inquiry->id, "{$by->name} assigned you to {$inquiry->reference} as its {$role->label()}, in place of {$from->name}.");
        $this->notifications->send([$from], NotificationType::Inquiry, $inquiry->id, "{$by->name} reassigned {$inquiry->reference}: {$to->name} is now its {$role->label()}.");
    }
}
