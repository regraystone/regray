<?php

use App\Enums\Role;
use App\Http\Middleware\TouchLastSeen;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

/** The thread header's `lastSeenAt`, as `$viewer` reads the thread. */
function lastSeenIn(User $viewer, int $conversationId): ?string
{
    return test()->actingAs($viewer)->getJson(route('inbox.thread', $conversationId))
        ->assertOk()
        ->json('conversation.lastSeenAt');
}

it('stamps when a signed-in user was last seen, without touching updated_at', function (): void {
    $client = inquiryClient();
    $updatedAt = $client->updated_at;
    $this->travel(5)->minutes();

    $this->actingAs($client)->get(route('inbox.index'))->assertOk();

    $client->refresh();
    expect($client->last_seen_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($client->updated_at?->toIso8601String())->toBe($updatedAt?->toIso8601String());
});

it('writes at most once a minute', function (): void {
    $client = inquiryClient();
    $this->actingAs($client)->get(route('inbox.index'))->assertOk();
    $first = $client->refresh()->last_seen_at;

    $this->travel(TouchLastSeen::EVERY_SECONDS - 10)->seconds();
    $this->actingAs($client)->get(route('inbox.index'))->assertOk();
    expect($client->refresh()->last_seen_at?->toIso8601String())->toBe($first?->toIso8601String());

    $this->travel(20)->seconds();
    $this->actingAs($client)->get(route('inbox.index'))->assertOk();
    expect($client->refresh()->last_seen_at?->toIso8601String())->toBe(now()->toIso8601String());
});

it('leaves a guest alone', function (): void {
    $this->get('/')->assertOk();

    expect(User::query()->whereNotNull('last_seen_at')->exists())->toBeFalse();
});

it('shows staff when the client of a Regray Team thread was last seen', function (): void {
    $client = inquiryClient();
    $client->forceFill(['last_seen_at' => Carbon::parse('2026-11-30 09:15:00')])->save();
    $marketing = messagingStaff(Role::Marketing);
    $thread = supportThreadFor($client);

    expect(lastSeenIn($marketing, $thread->id))->toBe(Carbon::parse('2026-11-30 09:15:00')->toIso8601String());
});

it('shows the client when the staff member handling their thread was last seen, and nobody while it is unclaimed', function (): void {
    $client = inquiryClient();
    $marketing = messagingStaff(Role::Marketing);
    $marketing->forceFill(['last_seen_at' => Carbon::parse('2026-11-30 08:00:00')])->save();
    $thread = supportThreadFor($client);

    expect(lastSeenIn($client, $thread->id))->toBeNull();

    $thread->forceFill(['assigned_to' => $marketing->id, 'assigned_at' => now()])->save();

    expect(lastSeenIn($client, $thread->id))->toBe(Carbon::parse('2026-11-30 08:00:00')->toIso8601String());
});

it('says nothing for someone not seen since it was recorded', function (): void {
    $client = inquiryClient();
    $thread = supportThreadFor($client);

    expect(lastSeenIn(messagingStaff(Role::Marketing), $thread->id))->toBeNull();
});

it('gives a group the other members’ times, newest first, and no single last seen', function (): void {
    $sales = messagingStaff(Role::Sales);
    $client = inquiryClient();
    $client->forceFill(['last_seen_at' => Carbon::parse('2026-11-30 09:15:00')])->save();
    $accounting = messagingStaff(Role::Accounting, 'Accounting');
    $accounting->forceFill(['last_seen_at' => Carbon::parse('2026-11-30 10:00:00')])->save();
    $logistics = messagingStaff(Role::Logistics, 'Logistics');
    $group = groupConversation([$sales, $client, $accounting, $logistics]);

    $conversation = $this->actingAs($sales)->getJson(route('inbox.thread', $group->id))
        ->assertOk()
        ->json('conversation');

    // The reader's own (stamped by this very request) and logistics, never seen, are left out.
    expect($conversation['lastSeenAt'])->toBeNull()
        ->and($conversation['membersLastSeenAt'])->toBe([
            Carbon::parse('2026-11-30 10:00:00')->toIso8601String(),
            Carbon::parse('2026-11-30 09:15:00')->toIso8601String(),
        ]);
});

it('gives a thread that is not a group no members’ times', function (): void {
    $client = inquiryClient();
    $client->forceFill(['last_seen_at' => now()])->save();
    $thread = supportThreadFor($client);

    $this->actingAs(messagingStaff(Role::Marketing))->getJson(route('inbox.thread', $thread->id))
        ->assertOk()
        ->assertJsonPath('conversation.membersLastSeenAt', null);
});
