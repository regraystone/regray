<?php

use App\Enums\ConversationMemberRole;
use App\Enums\InquiryStatus;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Models\Inquiry;
use App\Models\InquiryCoordinatorAssignment;
use App\Models\User;
use App\Models\UserNotification;
use App\Repositories\Contracts\ConversationMemberRepositoryInterface;
use App\Services\AccountDeletionService;
use App\Services\CoordinatorService;
use App\Services\Message\GroupConversationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * A closed inquiry's service coordinator: logistics names one when it closes
 * the inquiry, or later for one closed without one; the owner and the admin
 * may change it. The coordinator joins the inquiry's group chat (and a
 * replaced one leaves it), reads it as its coordinator, and the client sees
 * their name as the after-sales contact.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Storage::fake(config('inquiry.disk'));
    $this->client = User::factory()->role(Role::Client)->create();
    $this->logistics = User::factory()->role(Role::Logistics)->create();
    $this->coordinator = User::factory()->role(Role::ServiceCoordinator)->create(['name' => 'Cora Coordinator']);
});

/** An inquiry at installation, which logistics may close. */
function installingInquiry(User $client, string $reference = 'INQ-K1'): Inquiry
{
    return makeInquiry($client, attributes: ['reference' => $reference, 'status' => InquiryStatus::Installation]);
}

/** An inquiry already closed, with no coordinator. */
function closedInquiry(User $client, string $reference = 'INQ-K2'): Inquiry
{
    return makeInquiry($client, attributes: ['reference' => $reference, 'status' => InquiryStatus::Closed]);
}

function closeAs(User $logistics, string $reference, array $data = []): TestResponse
{
    return test()->actingAs($logistics)->postJson(route('inquiries.status', $reference), ['track' => 'process', 'to' => 'completed', 'note' => 'Installed.', ...$data]);
}

it('makes logistics name a service coordinator when it closes an inquiry', function (): void {
    $inquiry = installingInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);

    closeAs($this->logistics, 'INQ-K1')->assertUnprocessable()->assertJsonValidationErrors(['coordinatorId']);

    expect($inquiry->refresh()->status)->toBe(InquiryStatus::Installation);

    closeAs($this->logistics, 'INQ-K1', ['coordinatorId' => $this->coordinator->id])->assertRedirect();

    $assignment = InquiryCoordinatorAssignment::query()->sole();

    expect($inquiry->refresh()->status)->toBe(InquiryStatus::Closed)
        ->and($inquiry->coordinator_id)->toBe($this->coordinator->id)
        ->and($assignment->assigned_by)->toBe($this->logistics->id)
        ->and($assignment->previous_coordinator_id)->toBeNull()
        ->and(UserNotification::query()->where('user_id', $this->coordinator->id)->where('target_id', $inquiry->id)->exists())->toBeTrue();
});

it('refuses a coordinator who is not an active service coordinator', function (Closure $pick): void {
    $inquiry = installingInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);

    closeAs($this->logistics, 'INQ-K1', ['coordinatorId' => $pick()->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coordinatorId' => 'Choose the service coordinator who will look after this client.']);

    expect($inquiry->refresh()->coordinator_id)->toBeNull();
})->with([
    'someone from logistics' => [fn () => User::factory()->role(Role::Logistics)->create()],
    'a deactivated coordinator' => [fn () => User::factory()->role(Role::ServiceCoordinator)->inactive()->create()],
    'an archived coordinator' => [fn () => User::factory()->role(Role::ServiceCoordinator)->archived()->create()],
]);

it('says so when there is no service coordinator to name', function (): void {
    $this->coordinator->syncRoles([Role::Logistics->value]);
    letStaffRead(installingInquiry($this->client), $this->logistics);

    closeAs($this->logistics, 'INQ-K1', ['coordinatorId' => $this->coordinator->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coordinatorId' => CoordinatorService::NONE_YET]);
});

it('ignores a coordinator sent with any move other than a close', function (): void {
    $inquiry = installingInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);

    closeAs($this->logistics, 'INQ-K1', ['to' => 'delayed', 'coordinatorId' => $this->coordinator->id])->assertRedirect();

    expect($inquiry->refresh()->coordinator_id)->toBeNull()
        ->and(InquiryCoordinatorAssignment::query()->exists())->toBeFalse();
});

it('puts the coordinator in the inquiry\'s group chat, where they read and send as its coordinator', function (): void {
    $inquiry = installingInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);
    $group = groupConversation([$this->client, $this->logistics], attributes: ['inquiry_id' => $inquiry->id]);

    expect($this->coordinator->can('view', $group))->toBeFalse();

    closeAs($this->logistics, 'INQ-K1', ['coordinatorId' => $this->coordinator->id])->assertRedirect();

    expect(app(ConversationMemberRepositoryInterface::class)->find($group->id, $this->coordinator->id)?->role)->toBe(ConversationMemberRole::Member)
        ->and($this->coordinator->can('view', $group->refresh()))->toBeTrue()
        ->and($this->coordinator->can('send', $group))->toBeTrue()
        ->and($inquiry->refresh()->handlers()->where('user_id', $this->coordinator->id)->exists())->toBeFalse('a coordinator is not one of its handlers');

    // Another coordinator reads the closed inquiry, but not its chat.
    $other = User::factory()->role(Role::ServiceCoordinator)->create();

    expect($inquiry->isVisibleTo($other))->toBeTrue()
        ->and($other->can('view', $group))->toBeFalse();
});

it('lets logistics give a coordinator to an inquiry closed without one, from the Inquiry list', function (): void {
    $inquiry = closedInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);

    $row = collect($this->actingAs($this->logistics)->get(route('inquiry.index'))->viewData('page')['props'])
        ->pipe(fn ($props) => ['row' => collect($props['inquiries']['data'])->firstWhere('reference', 'INQ-K2'), 'coordinators' => $props['coordinators']]);

    expect($row['row']['actions'])->toContain('coordinator')
        ->and($row['row']['coordinator'])->toBeNull()
        ->and($row['coordinators'])->toBe([['id' => $this->coordinator->id, 'name' => 'Cora Coordinator']]);

    $this->actingAs($this->logistics)->post(route('inquiries.coordinator', 'INQ-K2'), ['coordinatorId' => $this->coordinator->id])->assertRedirect();

    expect($inquiry->refresh()->coordinator_id)->toBe($this->coordinator->id);

    // Once it has one, logistics cannot change it.
    $row = collect($this->actingAs($this->logistics)->get(route('inquiry.index'))->viewData('page')['props']['inquiries']['data'])->firstWhere('reference', 'INQ-K2');
    $other = User::factory()->role(Role::ServiceCoordinator)->create();

    expect($row['actions'])->not->toContain('coordinator')
        ->and($row['coordinator'])->toBe(['id' => $this->coordinator->id, 'name' => 'Cora Coordinator']);

    $this->actingAs($this->logistics)->postJson(route('inquiries.coordinator', 'INQ-K2'), ['coordinatorId' => $other->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coordinatorId' => 'INQ-K2 already has a service coordinator. Only the owner or an admin can change it.']);

    expect($inquiry->refresh()->coordinator_id)->toBe($this->coordinator->id);
});

it('gives a coordinator only to a closed inquiry', function (): void {
    letStaffRead(installingInquiry($this->client), $this->logistics);

    $this->actingAs($this->logistics)->postJson(route('inquiries.coordinator', 'INQ-K1'), ['coordinatorId' => $this->coordinator->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coordinatorId']);
});

it('keeps the roles without inquiries.coordinator from assigning one', function (Role $role): void {
    $user = User::factory()->role($role)->create();
    $inquiry = closedInquiry($this->client);
    letStaffRead($inquiry, $user);

    $this->actingAs($user)->postJson(route('inquiries.coordinator', 'INQ-K2'), ['coordinatorId' => $this->coordinator->id])
        ->assertForbidden();
})->with([Role::Sales, Role::Accounting, Role::ServiceCoordinator, Role::Inspector]);

it('lets the owner and the admin change the coordinator, moving the group chat to the new one', function (Role $role): void {
    $changer = User::factory()->role($role)->create();
    $inquiry = installingInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);
    $group = groupConversation([$this->client, $this->logistics], attributes: ['inquiry_id' => $inquiry->id]);
    closeAs($this->logistics, 'INQ-K1', ['coordinatorId' => $this->coordinator->id])->assertRedirect();
    $next = User::factory()->role(Role::ServiceCoordinator)->create(['name' => 'Nico Next']);

    $this->actingAs($changer)->postJson(route('inquiries.coordinator', 'INQ-K1'), ['coordinatorId' => $this->coordinator->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coordinatorId' => "Cora Coordinator is already INQ-K1's service coordinator."]);

    $this->actingAs($changer)->post(route('inquiries.coordinator', 'INQ-K1'), ['coordinatorId' => $next->id])->assertRedirect();

    $members = app(ConversationMemberRepositoryInterface::class);
    $latest = InquiryCoordinatorAssignment::query()->latest('id')->first();

    expect($inquiry->refresh()->coordinator_id)->toBe($next->id)
        ->and($latest->previous_coordinator_id)->toBe($this->coordinator->id)
        ->and($latest->assigned_by)->toBe($changer->id)
        ->and($members->find($group->id, $this->coordinator->id))->toBeNull()
        ->and($members->find($group->id, $next->id))->not->toBeNull()
        ->and($this->coordinator->can('view', $group->refresh()))->toBeFalse()
        ->and($next->can('send', $group))->toBeTrue();

    $history = $this->actingAs($changer)->get(route('inquiry.show', 'INQ-K1'))->viewData('page')['props']['inquiry']['history'];
    $coordinatorEntries = array_values(array_filter($history, fn (array $entry): bool => $entry['track'] === 'coordinator'));

    expect(array_map(fn (array $entry): array => [$entry['status'], $entry['coordinator'], $entry['by']['name']], $coordinatorEntries))->toBe([
        ['assigned', 'Cora Coordinator', $this->logistics->name],
        ['changed', 'Nico Next', $changer->name],
    ]);
})->with([Role::Owner, Role::Admin]);

it('shows the client their coordinator\'s name, and none of the assignment history', function (): void {
    $inquiry = installingInquiry($this->client);
    letStaffRead($inquiry, $this->logistics);
    closeAs($this->logistics, 'INQ-K1', ['coordinatorId' => $this->coordinator->id])->assertRedirect();

    $details = $this->actingAs($this->client)->get(route('quote.show', 'INQ-K1'))->viewData('page')['props']['inquiry'];

    expect($details['coordinator'])->toBe(['name' => 'Cora Coordinator'])
        ->and(array_column($details['history'], 'track'))->not->toContain('coordinator');

    $staff = $this->actingAs($this->coordinator)->get(route('inquiry.show', 'INQ-K1'))->assertOk()->viewData('page')['props']['inquiry'];

    expect($staff['coordinator'])->toBe(['name' => 'Cora Coordinator']);
});

it('takes the coordinator into a group chat made after the inquiry closed', function (): void {
    $sales = User::factory()->role(Role::Sales)->create();
    $technical = User::factory()->role(Role::Technical)->create();
    $marketing = User::factory()->role(Role::Marketing)->create();
    $inquiry = closedInquiry($this->client);
    $inquiry->forceFill(['coordinator_id' => $this->coordinator->id, 'created_by' => $marketing->id, 'marketing_status' => LeadStatus::Won, 'marketing_status_changed_at' => now()])->save();

    $conversation = DB::transaction(fn () => app(GroupConversationService::class)
        ->create($marketing, 'After sales', [$sales->id, $technical->id], $this->client->id, $inquiry->id));

    expect(app(ConversationMemberRepositoryInterface::class)->find($conversation->id, $this->coordinator->id)?->role)->toBe(ConversationMemberRole::Member);
});

it('keeps a coordinator off an open inquiry, and anyone but a coordinator off a closed one, in the database', function (): void {
    $open = installingInquiry($this->client);
    $closed = closedInquiry($this->client);

    expect(fn () => DB::transaction(fn () => $open->forceFill(['coordinator_id' => $this->coordinator->id])->save()))
        ->toThrow(QueryException::class, 'chk_inquiries_coordinator_closed');

    expect(fn () => DB::transaction(fn () => $closed->forceFill(['coordinator_id' => $this->logistics->id])->save()))
        ->toThrow(QueryException::class, "Only a service coordinator can be an inquiry's coordinator.");
});

it('keeps a coordinator\'s account from being deleted while it holds an inquiry', function (): void {
    $inquiry = closedInquiry($this->client);
    $inquiry->forceFill(['coordinator_id' => $this->coordinator->id])->save();

    expect(app(AccountDeletionService::class)->check($this->coordinator))
        ->toMatchArray(['allowed' => false, 'inquiries' => 1]);
});
