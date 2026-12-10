<?php

use App\Enums\AssistantMessageStatus;
use App\Enums\Role;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantSetting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
 * Sending a message to the AI Assistant: what is saved, what streams back,
 * and when it is refused. Claude is a scripted fake (FakeAssistantModel).
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->sales = User::factory()->role(Role::Sales)->create();
});

/** Send a message and read its whole reply: the stream only runs as it is read. */
function askAssistant(User $user, string $text, ?int $conversationId = null)
{
    $response = test()->actingAs($user)->postJson(route('assistant.messages.store'), [
        'text' => $text,
        'conversation_id' => $conversationId,
    ]);

    if ($response->baseResponse instanceof StreamedResponse) {
        $response->streamedContent();
    }

    return $response;
}

it('saves the question and the reply, and streams the reply as it arrives', function (): void {
    fakeAssistant([['text' => 'You won 3 contracts this month.']]);

    $response = askAssistant($this->sales, 'How many contracts did I win this month?');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('text/event-stream');

    $events = streamedEvents($response);
    $conversation = AssistantConversation::query()->sole();

    expect($events[0])->toBe(['conversation', ['id' => $conversation->id, 'title' => 'How many contracts did I win this month?', 'replyId' => $conversation->messages()->where('role', 'assistant')->value('id')]])
        ->and(collect($events)->where(0, 'delta')->pluck('1.text')->implode(''))->toBe('You won 3 contracts this month.')
        ->and(collect($events)->last())->toBe(['done', ['status' => 'complete']])
        ->and($conversation->user_id)->toBe($this->sales->id);

    [$question, $reply] = $conversation->messages()->get()->all();

    expect($question->role)->toBe('user')
        ->and($question->text)->toBe('How many contracts did I win this month?')
        ->and($reply->role)->toBe('assistant')
        ->and($reply->text)->toBe('You won 3 contracts this month.')
        ->and($reply->status)->toBe(AssistantMessageStatus::Complete)
        ->and($reply->model)->toBe('fake-model')
        ->and($reply->input_tokens)->toBe(100)
        ->and($reply->output_tokens)->toBe(20);
});

it('runs the lookups the model asks for as the person asking, and keeps their chips and sources', function (): void {
    $fake = fakeAssistant([
        ['text' => '', 'tools' => [['collections', ['limit' => 5]]]],
        ['text' => 'Nothing is left to collect.'],
    ]);

    $events = streamedEvents(askAssistant($this->sales, 'What is left to collect?'));

    expect(collect($events)->where(0, 'tool')->pluck('1.label')->all())->toBe(['Read balances to collect']);

    $result = $fake->toolResults(1)['toolu_0'];
    expect(json_decode($result['content'], true)['balanceToCollect'])->toBe(['count' => 0, 'total' => '0.00']);

    $reply = AssistantMessage::query()->where('role', 'assistant')->sole();

    expect($reply->text)->toBe('Nothing is left to collect.')
        ->and($reply->tools->pluck('label')->all())->toBe(['Read balances to collect'])
        ->and($reply->sources->pluck('kind')->all())->toBe(['payments'])
        // Sales may not open the Sales page, so the source is plain text.
        ->and(collect($events)->firstWhere(0, 'sources')[1]['sources'][0]['href'])->toBeNull()
        ->and($reply->input_tokens)->toBe(200);
});

it('tells the model a lookup it may not make is not available', function (): void {
    AssistantSetting::current()->update(['read_backlog' => false]);
    $fake = fakeAssistant([
        ['tools' => [['backlog', ['which' => 'open', 'limit' => 5]]]],
        ['text' => 'I can’t read the backlog right now.'],
    ]);

    askAssistant($this->sales, 'Open back jobs?')->assertOk();

    expect(collect($fake->calls[0]['tools'])->pluck('name')->all())->not->toContain('backlog')
        ->and($fake->toolResults(1)['toolu_0'])->toMatchArray(['content' => 'That lookup is not available.', 'isError' => true]);
});

it('sends the chat so far as text, so every answer looks its figures up again', function (): void {
    $fake = fakeAssistant([['text' => 'First answer.'], ['text' => 'Second answer.']]);

    askAssistant($this->sales, 'First question')->assertOk();
    $conversation = AssistantConversation::query()->sole();
    askAssistant($this->sales, 'Second question', $conversation->id)->assertOk();

    expect($fake->calls[1]['messages'])->toBe([
        ['role' => 'user', 'content' => 'First question'],
        ['role' => 'assistant', 'content' => 'First answer.'],
        ['role' => 'user', 'content' => 'Second question'],
    ])
        ->and($conversation->messages()->count())->toBe(4);
});

it('keeps a reply that failed as failed, and says so', function (): void {
    fakeAssistant([['throw' => true]]);

    $events = streamedEvents(askAssistant($this->sales, 'Total sales?'));

    expect(collect($events)->last()[0])->toBe('error')
        ->and(AssistantMessage::query()->where('role', 'assistant')->sole()->status)->toBe(AssistantMessageStatus::Failed);
});

it('refuses, saving nothing, while it is not set up, turned off or out of today\'s messages', function (): void {
    $fake = fakeAssistant(configured: false);
    askAssistant($this->sales, 'Hello')->assertStatus(503)->assertJson(['availability' => 'unconfigured']);

    $fake->configured = true;
    AssistantSetting::current()->update(['enabled' => false]);
    askAssistant($this->sales, 'Hello')->assertStatus(423)->assertJson(['availability' => 'off']);

    AssistantSetting::current()->update(['enabled' => true, 'daily_limit' => 1]);
    askAssistant($this->sales, 'Hello')->assertOk();
    askAssistant($this->sales, 'Again')->assertStatus(429)->assertJson(['availability' => 'limit']);

    expect(AssistantMessage::query()->where('role', 'user')->count())->toBe(1);
});

it('does not let anyone write in or open someone else\'s chat', function (): void {
    fakeAssistant([['text' => 'Mine.']]);
    $owner = User::factory()->role(Role::Owner)->create();
    askAssistant($owner, 'The owner\'s question')->assertOk();
    $theirs = AssistantConversation::query()->sole();

    askAssistant($this->sales, 'Sneaking in', $theirs->id)->assertNotFound();
    $this->actingAs($this->sales)->get(route('assistant.index', ['chat' => $theirs->id]))->assertNotFound();
    $this->actingAs($this->sales)->patch(route('assistant.conversations.update', $theirs), ['title' => 'Mine now'])->assertNotFound();
    $this->actingAs($this->sales)->delete(route('assistant.conversations.destroy', $theirs))->assertNotFound();

    expect($theirs->refresh()->title)->toBe('The owner\'s question');
});

it('is closed to staff without the assistant', function (): void {
    $marketing = User::factory()->role(Role::Marketing)->create();

    askAssistant($marketing, 'Hello')->assertForbidden();
});

it('lists only the reader\'s own chats, and opens one with its messages', function (): void {
    fakeAssistant([['text' => 'Answer.']]);
    askAssistant($this->sales, 'My question')->assertOk();
    $mine = AssistantConversation::query()->sole();
    AssistantConversation::query()->create([
        'user_id' => User::factory()->role(Role::Owner)->create()->id,
        'title' => 'Not mine',
        'last_message_at' => now(),
    ]);

    $this->actingAs($this->sales)
        ->get(route('assistant.index', ['chat' => $mine->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ai-assistant')
            ->has('conversations', 1)
            ->where('conversations.0.title', 'My question')
            ->where('conversation.id', $mine->id)
            ->has('conversation.messages', 2)
            ->where('conversation.messages.1.text', 'Answer.')
            ->where('assistant.availability', 'ready')
            ->where('assistant.remainingToday', 99));
});

it('renames, pins and deletes the reader\'s own chat', function (): void {
    $chat = AssistantConversation::query()->create([
        'user_id' => $this->sales->id,
        'title' => 'Old title',
        'last_message_at' => now(),
    ]);

    $this->actingAs($this->sales)->patch(route('assistant.conversations.update', $chat), ['title' => 'New title', 'pinned' => true])->assertRedirect();
    expect($chat->refresh())->title->toBe('New title')->pinned_at->not->toBeNull();

    $this->actingAs($this->sales)->delete(route('assistant.conversations.destroy', $chat))->assertRedirect();
    expect(AssistantConversation::query()->count())->toBe(0);
});

it('titles a chat from the first line of its first question, cut at a word', function (): void {
    expect(AssistantConversation::titleFrom("What are our total sales?\nAnd more"))->toBe('What are our total sales?')
        ->and(AssistantConversation::titleFrom(str_repeat('word ', 30)))->toEndWith('…')
        ->and(mb_strlen(AssistantConversation::titleFrom(str_repeat('word ', 30))))->toBeLessThanOrEqual(61);
});

it('deletes chats past the history AI Settings keeps', function (): void {
    AssistantSetting::current()->update(['keep_history_days' => 30]);
    $old = AssistantConversation::query()->create(['user_id' => $this->sales->id, 'title' => 'Old', 'last_message_at' => now()->subDays(31)]);
    $recent = AssistantConversation::query()->create(['user_id' => $this->sales->id, 'title' => 'Recent', 'last_message_at' => now()->subDays(29)]);

    expect(Artisan::call('model:prune', ['--model' => [AssistantConversation::class]]))->toBe(0);

    expect(AssistantConversation::query()->pluck('id')->all())->toBe([$recent->id]);
});
