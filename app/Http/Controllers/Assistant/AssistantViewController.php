<?php

namespace App\Http\Controllers\Assistant;

use App\Enums\AssistantMessageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\SendAssistantMessageRequest;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantMessageSource;
use App\Models\AssistantMessageTool;
use App\Models\AssistantSetting;
use App\Models\User;
use App\Services\Assistant\AssistantChatService;
use App\Services\Assistant\AssistantSettingsService;
use App\Services\Assistant\SourceLinks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The AI Assistant's pages: the chat, which admin, owner and sales open, with
 * the reader's own saved chats and the one open (`?chat=`); and the admin's
 * AI Settings.
 */
class AssistantViewController extends Controller
{
    /** The chats listed on the left, newest first. */
    private const CONVERSATIONS_SHOWN = 200;

    /** A reply still marked as arriving after this long lost its request: it shows as stopped. */
    private const STALE_STREAM_MINUTES = 10;

    public function __construct(
        private readonly AssistantChatService $chats,
        private readonly SourceLinks $links,
    ) {}

    public function chat(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $settings = AssistantSetting::current();
        $open = null;

        if ($request->filled('chat')) {
            $open = AssistantConversation::query()
                ->whereKey((int) $request->query('chat'))
                ->where('user_id', $user->id)
                ->with(['messages.tools', 'messages.sources'])
                ->first();

            abort_if($open === null, 404);
        }

        $used = $this->chats->usedToday($user);

        return Inertia::render('ai-assistant', [
            'conversations' => AssistantConversation::query()
                ->where('user_id', $user->id)
                ->orderByDesc('last_message_at')
                ->limit(self::CONVERSATIONS_SHOWN)
                ->get(['id', 'title', 'pinned_at', 'last_message_at'])
                ->map(fn (AssistantConversation $conversation): array => [
                    'id' => $conversation->id,
                    'title' => $conversation->title,
                    'pinned' => $conversation->pinned_at !== null,
                    'updatedAt' => $conversation->last_message_at->toIso8601String(),
                ])
                ->values(),
            'conversation' => $open === null ? null : [
                'id' => $open->id,
                'title' => $open->title,
                'pinned' => $open->pinned_at !== null,
                'messages' => $open->messages->map(fn (AssistantMessage $message): array => $this->message($user, $message))->values(),
            ],
            'assistant' => [
                'name' => $settings->name,
                'disclaimer' => $settings->disclaimer,
                'availability' => $this->chats->availability($user, $settings),
                'dailyLimit' => $settings->daily_limit,
                'remainingToday' => max(0, $settings->daily_limit - $used),
                'maxLength' => SendAssistantMessageRequest::MAX_LENGTH,
            ],
        ]);
    }

    public function settings(AssistantSettingsService $service): Response
    {
        $settings = AssistantSetting::current();

        return Inertia::render('ai-assistant-settings', [
            'settings' => AssistantSettingsService::snapshot($settings),
            'options' => [
                'keepHistoryDays' => AssistantSetting::KEEP_HISTORY_DAYS,
            ],
            'usage' => $service->usageThisMonth(),
            'configured' => filled(config('assistant.api_key')),
        ]);
    }

    /** @return array<string, mixed> */
    private function message(User $user, AssistantMessage $message): array
    {
        $status = $message->status === AssistantMessageStatus::Streaming
            && $message->updated_at->lt(now()->subMinutes(self::STALE_STREAM_MINUTES))
            ? AssistantMessageStatus::Stopped
            : $message->status;

        return [
            'id' => (string) $message->id,
            'role' => $message->role,
            'text' => $message->text,
            'status' => $status->value,
            'tools' => $message->tools->map(fn (AssistantMessageTool $tool): array => ['label' => $tool->label])->values()->all(),
            'sources' => $this->links->resolve($user, array_values($message->sources->map(fn (AssistantMessageSource $source): array => $source->toSource())->all())),
        ];
    }
}
