<?php

namespace App\Services\Assistant;

use App\Enums\AssistantMessageStatus;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantSetting;
use App\Models\User;
use App\Services\Assistant\Tools\AssistantTool;
use App\Services\Assistant\Tools\ToolInputException;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\StreamedEvent;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One message to the AI Assistant and its reply, streamed.
 *
 * Saves what was asked, then the reply as it arrives: the model may make
 * lookups (AssistantToolbox), each run as the person asking, before it
 * answers. Earlier messages go with it as text only, never their lookups, so
 * every answer looks its figures up again (the prompt says so too).
 *
 * The person may stop a reply: the stream then ends between two pieces and
 * the reply is kept as far as it got (`stopped`). An error keeps it as
 * `failed`.
 */
class AssistantChatService
{
    public function __construct(
        private readonly AssistantModel $model,
        private readonly AssistantToolbox $toolbox,
        private readonly AssistantPromptBuilder $prompts,
        private readonly SourceLinks $links,
    ) {}

    /**
     * Whether `$user` may send a message now: `ready`, `unconfigured` (no
     * API key), `off` (paused in AI Settings) or `limit` (today's messages
     * used).
     */
    public function availability(User $user, AssistantSetting $settings): string
    {
        return match (true) {
            ! $this->model->isConfigured() => 'unconfigured',
            ! $settings->enabled => 'off',
            $this->usedToday($user) >= $settings->daily_limit => 'limit',
            default => 'ready',
        };
    }

    /** The messages `$user` has sent today, on the studio's clock. */
    public function usedToday(User $user): int
    {
        $startOfDay = CarbonImmutable::now(ScheduleService::timezone())->startOfDay();

        return AssistantMessage::query()
            ->where('role', AssistantMessage::ROLE_USER)
            ->where('created_at', '>=', $startOfDay)
            ->whereHas('conversation', fn ($conversations) => $conversations->where('user_id', $user->id))
            ->count();
    }

    /**
     * Ask `$text` in `$conversation` (a new chat when null), streaming the
     * events the chat page reads: `conversation`, `tool`, `delta`, `sources`,
     * then `done`, or `error`.
     *
     * @return Generator<int, StreamedEvent>
     */
    public function reply(User $user, ?AssistantConversation $conversation, string $text, AssistantSetting $settings): Generator
    {
        [$conversation, $reply] = $this->start($user, $conversation, $text);

        yield new StreamedEvent('conversation', [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'replyId' => $reply->id,
        ]);

        $state = new ReplyState;

        try {
            $tools = $this->toolbox->for($user, $settings);
            $system = $this->prompts->system($user, $settings, $tools, CarbonImmutable::now(), $conversation);
            $definitions = array_values(array_map(fn (AssistantTool $tool): array => $tool->definition(), $tools));
            $messages = [...$this->history($conversation, $reply), ['role' => 'user', 'content' => $text]];
            $rounds = config()->integer('assistant.max_tool_rounds');

            for ($round = 1; ; $round++) {
                $stream = $this->model->stream($system, $messages, $definitions, $settings->effort);
                $separated = false;

                foreach ($stream as $piece) {
                    if (! $separated && $state->text !== '') {
                        $state->text .= "\n\n";
                        yield new StreamedEvent('delta', ['text' => "\n\n"]);
                    }

                    $separated = true;
                    $state->text .= $piece;

                    yield new StreamedEvent('delta', ['text' => $piece]);
                }

                $turn = $stream->getReturn();
                $state->add($turn->usage);
                $state->stopReason = $turn->stopReason;

                // Past its last round of lookups it answers with what it has.
                if ($turn->stopReason !== 'tool_use' || $turn->toolCalls === [] || $round > $rounds) {
                    break;
                }

                $results = [];

                foreach ($turn->toolCalls as $call) {
                    $tool = $tools[$call['name']] ?? null;
                    $label = $tool?->label($call['input']) ?? 'Looked something up';
                    $state->tools[] = ['label' => $label];

                    yield new StreamedEvent('tool', ['label' => $label]);

                    $results[] = $this->runTool($tool, $user, $conversation, $call, $state);
                }

                if ($round >= $rounds) {
                    $results[] = ['type' => 'text', 'text' => 'That is all the lookups for this answer: answer now with what you have.'];
                }

                $messages[] = ['role' => 'assistant', 'content' => $turn->content];
                $messages[] = ['role' => 'user', 'content' => $results];
            }

            if ($state->stopReason === 'refusal' && trim($state->text) === '') {
                $state->text = 'Sorry, I can’t help with that one.';
                yield new StreamedEvent('delta', ['text' => $state->text]);
            }

            if ($state->stopReason === 'max_tokens') {
                $state->text .= "\n\n_This answer was cut short._";
                yield new StreamedEvent('delta', ['text' => "\n\n_This answer was cut short._"]);
            }

            $this->finish($conversation, $reply, $state, AssistantMessageStatus::Complete);
            $state->finished = true;

            yield new StreamedEvent('sources', ['sources' => $this->links->resolve($user, $state->sources)]);
            yield new StreamedEvent('done', ['status' => AssistantMessageStatus::Complete->value]);
        } catch (Throwable $e) {
            report($e);
            $this->finish($conversation, $reply, $state, AssistantMessageStatus::Failed);
            $state->finished = true;

            yield new StreamedEvent('error', ['message' => 'The assistant couldn’t answer just now. Try again in a moment.']);
        } finally {
            // The person stopped the reply: the stream ended between two pieces.
            if (! $state->finished) {
                $this->finish($conversation, $reply, $state, AssistantMessageStatus::Stopped);
            }
        }
    }

    /**
     * Save the question and an empty reply to fill, in a new chat when there
     * is none. A reply of the chat still marked as arriving (one whose
     * request died) is stopped first.
     *
     * @return array{AssistantConversation, AssistantMessage}
     */
    private function start(User $user, ?AssistantConversation $conversation, string $text): array
    {
        return DB::transaction(function () use ($user, $conversation, $text): array {
            $now = now();
            $conversation ??= AssistantConversation::query()->create([
                'user_id' => $user->id,
                'title' => AssistantConversation::titleFrom($text),
                'last_message_at' => $now,
            ]);

            $conversation->messages()
                ->where('status', AssistantMessageStatus::Streaming->value)
                ->update(['status' => AssistantMessageStatus::Stopped->value]);

            $conversation->messages()->create([
                'role' => AssistantMessage::ROLE_USER,
                'text' => $text,
                'status' => AssistantMessageStatus::Complete,
            ]);

            $reply = $conversation->messages()->create([
                'role' => AssistantMessage::ROLE_ASSISTANT,
                'text' => '',
                'status' => AssistantMessageStatus::Streaming,
                'model' => $this->model->name(),
            ]);

            $conversation->forceFill(['last_message_at' => $now])->save();

            return [$conversation, $reply];
        });
    }

    /**
     * The chat so far, as text, oldest first: the latest messages before
     * this question, starting with something the person asked. Failed and
     * empty replies are left out.
     *
     * @return list<array{role: string, content: string}>
     */
    private function history(AssistantConversation $conversation, AssistantMessage $reply): array
    {
        $earlier = array_values(AssistantMessage::query()
            ->where('assistant_conversation_id', $conversation->id)
            ->where('id', '<', $reply->id)
            ->orderByDesc('id')
            ->skip(1) // the question just saved
            ->take(config()->integer('assistant.history_messages'))
            ->get(['role', 'text', 'status'])
            ->reverse()
            ->filter(fn (AssistantMessage $message): bool => trim($message->text) !== ''
                && $message->status !== AssistantMessageStatus::Failed)
            ->map(fn (AssistantMessage $message): array => ['role' => $message->role, 'content' => $message->text])
            ->all());

        while ($earlier !== [] && $earlier[0]['role'] !== AssistantMessage::ROLE_USER) {
            array_shift($earlier);
        }

        return $earlier;
    }

    /**
     * Run one lookup the model asked for, as `$user`, and say what it found
     * (or why it could not) as the model's tool result.
     *
     * @param  array{id: string, name: string, input: array<string, mixed>}  $call
     * @return array<string, mixed>
     */
    private function runTool(?AssistantTool $tool, User $user, AssistantConversation $conversation, array $call, ReplyState $state): array
    {
        if ($tool === null) {
            return ['type' => 'tool_result', 'toolUseID' => $call['id'], 'content' => 'That lookup is not available.', 'isError' => true];
        }

        try {
            $result = $tool->run($user, $call['input'], $conversation);
        } catch (ToolInputException $e) {
            return ['type' => 'tool_result', 'toolUseID' => $call['id'], 'content' => $e->getMessage(), 'isError' => true];
        }

        foreach ($result->sources as $source) {
            $state->addSource($source);
        }

        return ['type' => 'tool_result', 'toolUseID' => $call['id'], 'content' => $result->json()];
    }

    private function finish(AssistantConversation $conversation, AssistantMessage $reply, ReplyState $state, AssistantMessageStatus $status): void
    {
        $reply->forceFill([
            'text' => $state->text,
            'status' => $status,
            'stop_reason' => $state->stopReason,
            'input_tokens' => $state->usage['input'],
            'output_tokens' => $state->usage['output'],
            'cache_read_tokens' => $state->usage['cache_read'],
            'cache_write_tokens' => $state->usage['cache_write'],
        ])->save();

        $reply->keepLookups($state->tools, $status === AssistantMessageStatus::Failed ? [] : $state->sources);

        $conversation->forceFill(['last_message_at' => now()])->save();
    }
}
