<?php

use App\Enums\MessageType;
use App\Enums\Role;
use App\Enums\SystemEvent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\PendingNotification;
use App\Models\User;
use App\Services\Message\AfterHoursReplyService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config(['messaging.after_hours_reply' => true]);
});

/** Move the clock to a time in Manila, where business hours are kept. */
function atManilaTime(string $dateTime): void
{
    test()->travelTo(CarbonImmutable::parse($dateTime, 'Asia/Manila'));
}

function sendInThread(User $sender, Conversation $conversation, string $body = 'Hello, is anyone there?'): void
{
    test()->actingAs($sender)
        ->postJson(route('inbox.send', $conversation), ['body' => $body, 'clientKey' => (string) Str::uuid()])
        ->assertCreated();
}

function afterHoursReplies(Conversation $conversation): int
{
    return Message::query()
        ->where('conversation_id', $conversation->id)
        ->where('system_event', SystemEvent::AfterHours)
        ->count();
}

it('replies to a client who writes after hours, as a message from the team that notifies nobody', function (): void {
    $client = inquiryClient();
    $thread = supportThreadFor($client);
    messagingStaff(Role::Marketing);
    atManilaTime('2026-12-12 21:00');

    sendInThread($client, $thread);

    $messages = $this->actingAs($client)->getJson(route('inbox.thread', $thread))->assertOk()->json('messages');
    $reply = end($messages);

    expect($messages)->toHaveCount(2)
        ->and($messages[0]['body'])->toBe('Hello, is anyone there?')
        ->and($reply['type'])->toBe(MessageType::System->value)
        ->and($reply['systemEvent']['event'])->toBe('after_hours')
        ->and($reply['body'])->toBe(AfterHoursReplyService::BODY)
        ->and($reply['sender'])->toBeNull()
        ->and(PendingNotification::query()->where('message_id', $reply['id'])->exists())->toBeFalse();
});

it('replies only while closed: 6:00 PM up to 10:00 AM, every day', function (string $time, bool $replies): void {
    $client = inquiryClient();
    $thread = supportThreadFor($client);
    atManilaTime($time);

    sendInThread($client, $thread);

    expect(afterHoursReplies($thread))->toBe($replies ? 1 : 0);
})->with([
    'Sunday morning, before opening' => ['2026-12-13 09:59', true],
    'opening time' => ['2026-12-13 10:00', false],
    'Saturday afternoon' => ['2026-12-12 15:30', false],
    'a minute before closing' => ['2026-12-12 17:59', false],
    'closing time' => ['2026-12-12 18:00', true],
    'after midnight' => ['2026-12-13 02:00', true],
]);

it('replies once per evening in a thread, and again the next evening', function (): void {
    $client = inquiryClient();
    $thread = supportThreadFor($client);

    atManilaTime('2026-12-12 20:00');
    sendInThread($client, $thread);
    atManilaTime('2026-12-12 23:30');
    sendInThread($client, $thread, 'Still here');
    atManilaTime('2026-12-13 07:00');
    sendInThread($client, $thread, 'Good morning');

    expect(afterHoursReplies($thread))->toBe(1);

    atManilaTime('2026-12-13 19:00');
    sendInThread($client, $thread, 'One more question');

    expect(afterHoursReplies($thread))->toBe(2);
});

it('replies to a client in an inquiry group chat too', function (): void {
    $client = inquiryClient();
    $group = groupConversation([messagingStaff(Role::Marketing), $client]);
    atManilaTime('2026-12-12 22:00');

    sendInThread($client, $group);

    expect(afterHoursReplies($group))->toBe(1);
});

it('does not reply to staff who write after hours', function (): void {
    $client = inquiryClient();
    $marketing = messagingStaff(Role::Marketing);
    $group = groupConversation([$marketing, $client]);
    atManilaTime('2026-12-12 22:00');

    sendInThread($marketing, $group);

    expect(afterHoursReplies($group))->toBe(0);
});

it('does not reply when the reply is turned off', function (): void {
    config(['messaging.after_hours_reply' => false]);
    $client = inquiryClient();
    $thread = supportThreadFor($client);
    atManilaTime('2026-12-12 22:00');

    sendInThread($client, $thread);

    expect(afterHoursReplies($thread))->toBe(0);
});
