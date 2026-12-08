<?php

use App\Enums\ConversationMemberRole;
use App\Enums\ConversationType;
use App\Enums\Role;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\User;
use App\Repositories\Contracts\ConversationMemberRepositoryInterface;
use Database\Seeders\RolePermissionSeeder;

/*
 * The thread's info panel (the ⓘ in its header): a group's members, the
 * photos and files sent in the thread, newest first, whether the reader muted
 * it, and for an inquiry's group chat, where its inquiry opens for them. Only
 * for someone who may read the thread.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

function attach(Message $message, string $name, string $mime, int $size = 1024): MessageAttachment
{
    return $message->attachments()->create([
        'disk' => 'local',
        'path' => 'message-attachments/'.$name,
        'original_name' => $name,
        'mime_type' => $mime,
        'size_bytes' => $size,
    ]);
}

it('lists a group\'s members with their role and when they were last active', function (): void {
    $sales = messagingStaff(Role::Sales, 'Sam');
    $client = User::factory()->role(Role::Client)->create(['name' => 'Carla', 'last_seen_at' => now()->subMinutes(5)]);
    $viewer = messagingStaff(Role::Sales, 'Vic');
    $group = groupConversation([$sales, $client], [$viewer->id => ConversationMemberRole::Viewer]);
    app(ConversationMemberRepositoryInterface::class)->upsert($group->id, $viewer->id, ConversationMemberRole::Viewer);

    $members = $this->actingAs($sales)->getJson(route('inbox.info', $group))->assertOk()->json('members');

    expect(collect($members)->pluck('name')->all())->toBe(['Sam', 'Carla'])
        ->and(collect($members)->firstWhere('name', 'Carla'))->toMatchArray(['roleLabel' => 'Client', 'lastSeenAt' => $client->last_seen_at->toIso8601String()])
        ->and(collect($members)->firstWhere('name', 'Sam')['roleLabel'])->toBe('Sales Representative');
});

it('lists no members for a direct thread, whose header already names the person', function (): void {
    $one = messagingStaff(Role::Sales, 'Sam');
    $two = messagingStaff(Role::Technical, 'Tina');
    $direct = Conversation::query()->create(['type' => ConversationType::Direct, 'created_by' => $one->id, 'direct_key' => "{$one->id}:{$two->id}"]);
    foreach ([$one, $two] as $member) {
        app(ConversationMemberRepositoryInterface::class)->upsert($direct->id, $member->id, ConversationMemberRole::Member);
    }

    $this->actingAs($one)->getJson(route('inbox.info', $direct))->assertOk()->assertJsonPath('members', []);
});

it('splits the thread\'s photos from its files, newest first, leaving out removed messages', function (): void {
    $sales = messagingStaff(Role::Sales, 'Sam');
    $client = User::factory()->role(Role::Client)->create();
    $group = groupConversation([$sales, $client]);
    $first = textMessage($group, $client, 'Photos');
    attach($first, 'kitchen.jpg', 'image/jpeg');
    attach($first, 'plan.pdf', 'application/pdf', 2048);
    $second = textMessage($group, $sales, 'Quote');
    attach($second, 'quote.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    attach($second, 'sample.webp', 'image/webp');
    $removed = textMessage($group, $client, 'Oops');
    attach($removed, 'wrong.jpg', 'image/jpeg');
    $removed->delete();

    $info = $this->actingAs($client)->getJson(route('inbox.info', $group))->assertOk()->json();

    expect(collect($info['images'])->pluck('name')->all())->toBe(['sample.webp', 'kitchen.jpg'])
        ->and(collect($info['files'])->pluck('name')->all())->toBe(['quote.docx', 'plan.pdf'])
        ->and($info['files'][1])->toMatchArray(['mimeType' => 'application/pdf', 'size' => 2048, 'isImage' => false])
        ->and($info['files'][1]['url'])->toBe(route('inbox.attachments.show', MessageAttachment::query()->where('original_name', 'plan.pdf')->value('id'), absolute: false))
        ->and($info['files'][1]['sentAt'])->toBe($first->created_at->toIso8601String());
});

it('is for nobody who may not read the thread', function (): void {
    $group = groupConversation([messagingStaff(Role::Sales), User::factory()->role(Role::Client)->create()]);

    $this->actingAs(User::factory()->role(Role::Client)->create())->getJson(route('inbox.info', $group))->assertForbidden();
});

it('lets a member mute the thread and turn it back on, and says so', function (): void {
    $sales = messagingStaff(Role::Sales);
    $client = User::factory()->role(Role::Client)->create();
    $group = groupConversation([$sales, $client]);

    $this->actingAs($client)->getJson(route('inbox.info', $group))->assertJsonPath('muted', false);

    $this->actingAs($client)->postJson(route('inbox.mute', $group), ['muted' => true])->assertOk()->assertJsonPath('muted', true);
    expect(ConversationMember::query()->where('conversation_id', $group->id)->where('user_id', $client->id)->value('muted_at'))->not->toBeNull();
    $this->actingAs($client)->getJson(route('inbox.info', $group))->assertJsonPath('muted', true);

    $this->actingAs($client)->postJson(route('inbox.mute', $group), ['muted' => false])->assertOk()->assertJsonPath('muted', false);
    expect(ConversationMember::query()->where('conversation_id', $group->id)->where('user_id', $client->id)->value('muted_at'))->toBeNull();
});

it('offers no mute to a reader who is not a member, and refuses one', function (): void {
    // The support pool reads an unclaimed Regray Team thread without being a member of it.
    $marketing = messagingStaff(Role::Marketing);
    $thread = supportThreadFor(User::factory()->role(Role::Client)->create());

    $this->actingAs($marketing)->getJson(route('inbox.info', $thread))->assertOk()->assertJsonPath('muted', null);
    $this->actingAs($marketing)->postJson(route('inbox.mute', $thread), ['muted' => true])->assertForbidden();
});

it('leads to the inquiry of an inquiry\'s group chat, as each reader opens it', function (): void {
    seedInquiryCatalog();
    $client = inquiryClient();
    $inquiry = makeInquiry($client);
    $sales = messagingStaff(Role::Sales);
    assignInquiry($inquiry, $sales);
    $group = groupConversation([$client, $sales], attributes: ['inquiry_id' => $inquiry->id]);
    $plain = groupConversation([$client, $sales]);

    $this->actingAs($client)->getJson(route('inbox.info', $group))->assertJsonPath('inquiryUrl', route('quote.show', $inquiry->reference));
    $this->actingAs($sales)->getJson(route('inbox.info', $group))->assertJsonPath('inquiryUrl', route('inquiry.show', $inquiry->reference));
    $this->actingAs($sales)->getJson(route('inbox.info', $plain))->assertJsonPath('inquiryUrl', null);
});
