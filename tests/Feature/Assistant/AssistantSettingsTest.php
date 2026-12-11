<?php

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Models\AssistantConversation;
use App\Models\AssistantSetting;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/* The admin's AI Settings: saved, audited, and the admin's alone. */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->role(Role::Admin)->create();
});

function assistantSettingsInput(array $overrides = []): array
{
    return [
        ...AssistantSetting::DEFAULTS,
        'refused_topics' => implode("\n", AssistantSetting::DEFAULT_REFUSED_TOPICS),
        ...$overrides,
    ];
}

it('saves the settings and audits what changed', function (): void {
    $this->actingAs($this->admin)
        ->put(route('assistant.settings.update'), assistantSettingsInput(['tone' => 'concise', 'daily_limit' => 40, 'read_backlog' => false]))
        ->assertRedirect();

    $settings = AssistantSetting::current();
    expect($settings)->tone->toBe('concise')->daily_limit->toBe(40)->read_backlog->toBeFalse()->updated_by->toBe($this->admin->id);

    $audit = AuditLog::query()->where('auditable_type', $settings->getMorphClass())->sole();
    expect($audit->event)->toBe(AuditEvent::Updated)
        ->and(array_keys($audit->new_values))->toEqualCanonicalizing(['tone', 'daily_limit', 'read_backlog']);
});

it('keeps each topic it must decline as a row of its own, in order', function (): void {
    $this->actingAs($this->admin)
        ->put(route('assistant.settings.update'), assistantSettingsInput([
            'refused_topics' => "  Legal or tax advice \r\n\nStock prices\nlegal or tax advice\nSalaries",
        ]))
        ->assertRedirect();

    $settings = AssistantSetting::current();

    // Trimmed, blank and repeated lines dropped.
    expect($settings->refusedTopicList())->toBe(['Legal or tax advice', 'Stock prices', 'Salaries'])
        ->and($settings->refusedTopics()->pluck('position')->all())->toBe([0, 1, 2]);

    $audit = AuditLog::query()->where('auditable_type', $settings->getMorphClass())->sole();
    expect(array_keys($audit->new_values))->toBe(['refused_topics'])
        ->and($audit->new_values['refused_topics'])->toBe("Legal or tax advice\nStock prices\nSalaries");

    $this->actingAs($this->admin)
        ->get(route('assistant.settings'))
        ->assertInertia(fn (Assert $page) => $page->where('settings.refused_topics', "Legal or tax advice\nStock prices\nSalaries"));
});

it('starts with the default topics to decline, and can decline none', function (): void {
    expect(AssistantSetting::current()->refusedTopicList())->toBe(AssistantSetting::DEFAULT_REFUSED_TOPICS);

    $this->actingAs($this->admin)
        ->put(route('assistant.settings.update'), assistantSettingsInput(['refused_topics' => '']))
        ->assertRedirect();

    expect(AssistantSetting::current()->refusedTopics()->count())->toBe(0);
});

it('refuses too many topics, or one too long', function (string $topics): void {
    $this->actingAs($this->admin)
        ->put(route('assistant.settings.update'), assistantSettingsInput(['refused_topics' => $topics]))
        ->assertSessionHasErrors('refused_topics');

    expect(AssistantSetting::current()->refusedTopicList())->toBe(AssistantSetting::DEFAULT_REFUSED_TOPICS);
})->with([
    'too many' => [implode("\n", array_map(fn (int $n): string => "Topic {$n}", range(1, 21)))],
    'too long' => [str_repeat('a', 201)],
]);

it('refuses settings that do not make sense', function (): void {
    $this->actingAs($this->admin)
        ->put(route('assistant.settings.update'), assistantSettingsInput(['tone' => 'sarcastic', 'daily_limit' => 0, 'keep_history_days' => 7]))
        ->assertSessionHasErrors(['tone', 'daily_limit', 'keep_history_days']);
});

it('is the admin\'s alone', function (Role $role): void {
    $user = User::factory()->role($role)->create();

    $this->actingAs($user)->get(route('assistant.settings'))->assertForbidden();
    $this->actingAs($user)->put(route('assistant.settings.update'), assistantSettingsInput())->assertForbidden();
})->with([Role::Owner, Role::Sales]);

it('shows this month\'s usage beside the settings', function (): void {
    $chat = AssistantConversation::query()->create(['user_id' => $this->admin->id, 'title' => 'Chat', 'last_message_at' => now()]);
    $chat->messages()->create(['role' => 'user', 'text' => 'Hi', 'status' => 'complete']);
    $chat->messages()->create(['role' => 'assistant', 'text' => 'Hello', 'status' => 'complete', 'input_tokens' => 1_000_000, 'output_tokens' => 100_000]);

    $this->actingAs($this->admin)
        ->get(route('assistant.settings'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('ai-assistant-settings')
            ->where('settings.name', 'Regray Assistant')
            ->where('usage.messages', 1)
            ->where('usage.activeUsers', 1)
            // 1M input at $4 and 100k output at $20 a million.
            ->where('usage.estimatedCost', '$6.00'));
});
