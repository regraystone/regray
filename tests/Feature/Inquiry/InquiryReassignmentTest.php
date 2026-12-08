<?php

use App\Enums\ConversationMemberRole;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Events\Message\GroupCreated;
use App\Events\Message\GroupMemberRemoved;
use App\Models\Conversation;
use App\Models\Inquiry;
use App\Models\InquiryHandlerReassignment;
use App\Models\Message;
use App\Models\User;
use App\Models\UserNotification;
use App\Repositories\Contracts\ConversationMemberRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
 * The admin replacing one of an inquiry's assigned staff (sales, technical,
 * accounting, logistics) with another active staff member of the same role:
 * the new one takes over the inquiry and the old one's place in its group
 * chat; the old one loses both unless they still read the inquiry another
 * way. Nobody but the admin may, however the request is sent.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Storage::fake(config('inquiry.disk'));
    $this->admin = User::factory()->role(Role::Admin)->create(['name' => 'Ada Admin']);
    $this->client = User::factory()->role(Role::Client)->create();
    // At installation: won, so accounting and logistics may be assigned.
    $this->inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-R1', 'status' => InquiryStatus::Installation]);
});

function reassignAs(User $by, int $from, int $to, string $reference = 'INQ-R1'): TestResponse
{
    return test()->actingAs($by)->postJson(route('inquiries.staff.reassign', $reference), ['fromUserId' => $from, 'toUserId' => $to]);
}

function chatOf(Inquiry $inquiry, User ...$members): Conversation
{
    return groupConversation($members, attributes: ['inquiry_id' => $inquiry->id]);
}

/** @return list<int> */
function staffIdsOf(Inquiry $inquiry): array
{
    return $inquiry->handlers()->orderBy('user_id')->pluck('user_id')->all();
}

it('replaces any assigned staff member with another of the same role, moving the group chat to them', function (Role $role, string $label): void {
    Event::fake([GroupCreated::class, GroupMemberRemoved::class]);
    $old = User::factory()->role($role)->create(['name' => 'Olive Old']);
    $new = User::factory()->role($role)->create(['name' => 'Nina New']);
    assignInquiry($this->inquiry, $old);
    $chat = chatOf($this->inquiry, $this->client, $old);
    textMessage($chat, $old, 'Measurements are in.');

    reassignAs($this->admin, $old->id, $new->id)->assertRedirect();

    $members = app(ConversationMemberRepositoryInterface::class);
    $record = InquiryHandlerReassignment::query()->sole();

    expect(staffIdsOf($this->inquiry))->toBe([$new->id])
        ->and($record->role)->toBe($role)
        ->and($record->previous_user_id)->toBe($old->id)
        ->and($record->user_id)->toBe($new->id)
        ->and($record->assigned_by)->toBe($this->admin->id)
        // The new one is in the chat and may send; the old one is out of it.
        ->and($members->find($chat->id, $new->id)?->role)->toBe(ConversationMemberRole::Member)
        ->and($members->find($chat->id, $old->id))->toBeNull()
        ->and($new->can('send', $chat->refresh()))->toBeTrue()
        ->and($old->can('view', $chat))->toBeFalse()
        ->and($old->can('send', $chat))->toBeFalse()
        // The chat's history and the inquiry's state stay as they were.
        ->and(Message::query()->where('conversation_id', $chat->id)->pluck('body')->all())->toBe(['Measurements are in.'])
        ->and($this->inquiry->refresh()->status)->toBe(InquiryStatus::Installation)
        ->and(UserNotification::query()->where('user_id', $new->id)->value('body'))->toBe("Ada Admin assigned you to INQ-R1 as its {$label}, in place of Olive Old.")
        ->and(UserNotification::query()->where('user_id', $old->id)->value('body'))->toBe("Ada Admin reassigned INQ-R1: Nina New is now its {$label}.");

    $this->actingAs($new)->get(route('inquiry.show', 'INQ-R1'))->assertOk();
    $this->actingAs($old)->getJson(route('inbox.thread', $chat))->assertForbidden();
    $this->actingAs($old)->postJson(route('inbox.send', $chat), ['body' => 'Still here?', 'clientKey' => (string) Str::uuid()])->assertForbidden();

    Event::assertDispatched(GroupCreated::class, fn (GroupCreated $event): bool => $event->conversationId === $chat->id && $event->memberIds === [$new->id]);
    Event::assertDispatched(GroupMemberRemoved::class, fn (GroupMemberRemoved $event): bool => $event->conversationId === $chat->id && $event->userId === $old->id);
})->with([
    'sales' => [Role::Sales, 'Sales Representative'],
    'technical' => [Role::Technical, 'Technical Staff'],
    'accounting' => [Role::Accounting, 'Accounting Staff'],
    'logistics' => [Role::Logistics, 'Logistics Representative'],
]);

it('takes the inquiry away from a replaced sales or technical member', function (Role $role): void {
    $old = User::factory()->role($role)->create();
    $new = User::factory()->role($role)->create();
    assignInquiry($this->inquiry, $old);

    reassignAs($this->admin, $old->id, $new->id)->assertRedirect();

    $this->actingAs($old)->get(route('inquiry.show', 'INQ-R1'))->assertNotFound();
})->with([Role::Sales, Role::Technical]);

it('keeps someone in the chat who still reads the inquiry another way', function (): void {
    $old = User::factory()->role(Role::Sales)->create();
    $new = User::factory()->role(Role::Sales)->create();
    assignInquiry($this->inquiry, $old);
    // They opened it, which lets them read it whoever handles it.
    $this->inquiry->forceFill(['created_by' => $old->id])->save();
    $chat = chatOf($this->inquiry, $this->client, $old);

    reassignAs($this->admin, $old->id, $new->id)->assertRedirect();

    expect(app(ConversationMemberRepositoryInterface::class)->find($chat->id, $old->id))->not->toBeNull()
        ->and($old->can('send', $chat->refresh()))->toBeTrue()
        ->and(staffIdsOf($this->inquiry))->toBe([$new->id]);
});

it('reassigns an inquiry with no group chat without making one', function (): void {
    $old = User::factory()->role(Role::Technical)->create();
    $new = User::factory()->role(Role::Technical)->create();
    assignInquiry($this->inquiry, $old);

    reassignAs($this->admin, $old->id, $new->id)->assertRedirect();

    expect(staffIdsOf($this->inquiry))->toBe([$new->id])
        ->and(Conversation::query()->where('inquiry_id', $this->inquiry->id)->exists())->toBeFalse();
});

it('moves a walk-in\'s sales owner with its sales member', function (): void {
    $old = User::factory()->role(Role::Sales)->create();
    $new = User::factory()->role(Role::Sales)->create();
    DB::table('inquiries')->where('id', $this->inquiry->id)->update([
        'client_id' => null,
        'lead_id' => null,
        'client_record_id' => walkInClient()->id,
        'owner_user_id' => $old->id,
    ]);
    assignInquiry($this->inquiry, $old);

    reassignAs($this->admin, $old->id, $new->id)->assertRedirect();

    expect($this->inquiry->refresh()->owner_user_id)->toBe($new->id)
        ->and(staffIdsOf($this->inquiry))->toBe([$new->id]);
});

it('refuses everyone but the admin, however the request is sent', function (Closure $who): void {
    $old = User::factory()->role(Role::Sales)->create();
    $new = User::factory()->role(Role::Sales)->create();
    assignInquiry($this->inquiry, $old);
    $by = $who($this->inquiry, $old);

    reassignAs($by, $old->id, $new->id)->assertForbidden();

    expect(staffIdsOf($this->inquiry))->toContain($old->id)
        ->not->toContain($new->id)
        ->and(InquiryHandlerReassignment::query()->exists())->toBeFalse();
})->with([
    'the owner' => [fn () => User::factory()->role(Role::Owner)->create()],
    'the inspector' => [fn () => User::factory()->role(Role::Inspector)->create()],
    'the sales member themselves' => [fn (Inquiry $inquiry, User $old) => $old],
    'its technical member' => [function (Inquiry $inquiry) {
        $technical = User::factory()->role(Role::Technical)->create();
        assignInquiry($inquiry, $technical);

        return $technical;
    }],
    'its client' => [fn (Inquiry $inquiry) => $inquiry->client],
]);

it('is a 404 for staff who do not read the inquiry', function (): void {
    $old = User::factory()->role(Role::Sales)->create();
    assignInquiry($this->inquiry, $old);

    reassignAs(User::factory()->role(Role::Sales)->create(), $old->id, User::factory()->role(Role::Sales)->create()->id)->assertNotFound();
});

it('refuses a replacement who may not take the part', function (Closure $pick, string $message): void {
    $old = User::factory()->role(Role::Sales)->create(['name' => 'Olive Old']);
    assignInquiry($this->inquiry, $old);

    reassignAs($this->admin, $old->id, $pick($this->inquiry)->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['toUserId' => $message]);

    expect(staffIdsOf($this->inquiry))->toContain($old->id);
})->with([
    'another role' => [fn () => User::factory()->role(Role::Technical)->create(), "Choose an active Sales Representative to take Olive Old's place."],
    'a deactivated account' => [fn () => User::factory()->role(Role::Sales)->inactive()->create(), "Choose an active Sales Representative to take Olive Old's place."],
    'an archived account' => [fn () => User::factory()->role(Role::Sales)->archived()->create(), "Choose an active Sales Representative to take Olive Old's place."],
    'someone already on its staff' => [function (Inquiry $inquiry) {
        $other = User::factory()->role(Role::Sales)->create(['name' => 'Sam Second']);
        assignInquiry($inquiry, $other);

        return $other;
    }, 'Sam Second is already on INQ-R1\'s assigned staff.'],
]);

it('refuses to replace someone who is not on its staff, or with themselves', function (): void {
    $stranger = User::factory()->role(Role::Sales)->create();
    $new = User::factory()->role(Role::Sales)->create();

    reassignAs($this->admin, $stranger->id, $new->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['fromUserId' => "That person is not on INQ-R1's assigned staff."]);

    assignInquiry($this->inquiry, $stranger);

    reassignAs($this->admin, $stranger->id, $stranger->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['toUserId' => 'Choose someone else to take their place.']);
});

it('gives the admin alone the Reassign choices, and logs each change for staff', function (): void {
    $sales = User::factory()->role(Role::Sales)->create(['name' => 'Olive Old']);
    $technical = User::factory()->role(Role::Technical)->create(['name' => 'Tess Tech']);
    $next = User::factory()->role(Role::Sales)->create(['name' => 'Nina New']);
    User::factory()->role(Role::Sales)->inactive()->create(['name' => 'Ivan Inactive']);
    assignInquiry($this->inquiry, $sales, $technical);

    $choices = $this->actingAs($this->admin)->get(route('inquiry.show', 'INQ-R1'))->viewData('page')['props']['inquiry']['staffReassignment'];
    $salesRow = collect($choices)->firstWhere('userId', $sales->id);

    expect($salesRow['role'])->toBe('sales')
        ->and($salesRow['roleLabel'])->toBe('Sales Representative')
        ->and(array_column($salesRow['options'], 'name'))->toBe(['Nina New']);

    $owner = User::factory()->role(Role::Owner)->create();
    expect($this->actingAs($owner)->get(route('inquiry.show', 'INQ-R1'))->viewData('page')['props']['inquiry'])->not->toHaveKey('staffReassignment');

    reassignAs($this->admin, $sales->id, $next->id)->assertRedirect();

    $staffEntries = array_values(array_filter(
        $this->actingAs($owner)->get(route('inquiry.show', 'INQ-R1'))->viewData('page')['props']['inquiry']['history'],
        fn (array $entry): bool => $entry['track'] === 'staff',
    ));

    expect($staffEntries)->toHaveCount(1)
        ->and($staffEntries[0]['status'])->toBe('reassigned')
        ->and($staffEntries[0]['reassigned'])->toBe('Nina New in place of Olive Old (Sales Representative)')
        ->and($staffEntries[0]['by']['name'])->toBe('Ada Admin');

    $clientHistory = $this->actingAs($this->client)->get(route('quote.show', 'INQ-R1'))->viewData('page')['props']['inquiry']['history'];
    expect(array_column($clientHistory, 'track'))->not->toContain('staff');
});

it('never changes a reassignment once recorded', function (): void {
    $old = User::factory()->role(Role::Sales)->create();
    $new = User::factory()->role(Role::Sales)->create();
    assignInquiry($this->inquiry, $old);
    reassignAs($this->admin, $old->id, $new->id)->assertRedirect();

    expect(fn () => DB::transaction(fn () => InquiryHandlerReassignment::query()->update(['role' => 'technical'])))
        ->toThrow(QueryException::class, 'A staff reassignment is never changed.');
});
