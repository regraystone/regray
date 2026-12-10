<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\SendAssistantMessageRequest;
use App\Models\AssistantConversation;
use App\Models\AssistantSetting;
use App\Models\User;
use App\Services\Assistant\AssistantChatService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sending a message to the AI Assistant: the reply comes back as a stream of
 * server-sent events (AssistantChatService::reply()).
 *
 * Refused with JSON instead, and nothing saved, while the assistant is not
 * set up (503), turned off in AI Settings (423) or the person has used
 * today's messages (429).
 */
class AssistantMessageController extends Controller
{
    public function __construct(private readonly AssistantChatService $chats) {}

    public function store(SendAssistantMessageRequest $request): StreamedResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $settings = AssistantSetting::current();
        $conversation = null;

        if ($request->validated('conversation_id') !== null) {
            $conversation = AssistantConversation::query()
                ->whereKey((int) $request->validated('conversation_id'))
                ->where('user_id', $user->id)
                ->first();

            abort_if($conversation === null, 404);
        }

        $availability = $this->chats->availability($user, $settings);

        if ($availability !== 'ready') {
            return response()->json([
                'availability' => $availability,
                'message' => match ($availability) {
                    'unconfigured' => 'The AI Assistant isn’t set up yet.',
                    'off' => 'The AI Assistant is turned off for now.',
                    default => "You’ve used today’s {$settings->daily_limit} messages.",
                },
            ], match ($availability) {
                'unconfigured' => 503,
                'off' => 423,
                default => 429,
            });
        }

        // Keep going when the browser goes away, so a stopped reply is saved
        // as far as it got. No time limit is set: on Linux PHP's counts only
        // the script's own running time, not the wait for Claude.
        ignore_user_abort(true);

        $text = $request->text();

        return response()->eventStream(
            fn () => $this->chats->reply($user, $conversation, $text, $settings),
            ['X-Accel-Buffering' => 'no'],
            endStreamWith: null,
        );
    }
}
