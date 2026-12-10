<?php

namespace App\Services\Assistant;

use App\Enums\AuditEvent;
use App\Models\AssistantMessage;
use App\Models\AssistantSetting;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The admin's AI Settings: saving them, each change audited, and this
 * month's usage beside them.
 */
class AssistantSettingsService
{
    public function __construct(private readonly AuditLogRepositoryInterface $auditLogs) {}

    /**
     * @param  array<string, mixed>  $values  the row's own, validated (UpdateAssistantSettingsRequest::settings())
     * @param  list<string>  $refusedTopics
     */
    public function update(User $by, array $values, array $refusedTopics, ?string $ipAddress, ?string $userAgent): AssistantSetting
    {
        return DB::transaction(function () use ($by, $values, $refusedTopics, $ipAddress, $userAgent): AssistantSetting {
            $settings = AssistantSetting::current();
            $before = self::snapshot($settings);
            $settings->fill([...$values, 'updated_by' => $by->id])->save();

            if ($refusedTopics !== $settings->refusedTopicList()) {
                $settings->keepRefusedTopics($refusedTopics);
            }

            $after = self::snapshot($settings);

            $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));

            if ($changed !== []) {
                $this->auditLogs->record(
                    $by->id,
                    AuditEvent::Updated,
                    $settings,
                    array_intersect_key($before, array_flip($changed)),
                    array_intersect_key($after, array_flip($changed)),
                    $ipAddress,
                    $userAgent,
                );
            }

            return $settings;
        });
    }

    /**
     * This month on the studio's clock: messages people sent, how many people
     * sent them, and what the replies cost in US dollars, estimated from
     * their tokens (config('assistant.prices')).
     *
     * @return array{messages: int, activeUsers: int, estimatedCost: string}
     */
    public function usageThisMonth(): array
    {
        $from = CarbonImmutable::now(ScheduleService::timezone())->startOfMonth();

        $asked = AssistantMessage::query()
            ->join('assistant_conversations', 'assistant_conversations.id', '=', 'assistant_messages.assistant_conversation_id')
            ->where('assistant_messages.role', AssistantMessage::ROLE_USER)
            ->where('assistant_messages.created_at', '>=', $from)
            ->selectRaw('count(*) as messages, count(distinct assistant_conversations.user_id) as users')
            ->toBase()
            ->first();

        $tokens = AssistantMessage::query()
            ->where('role', AssistantMessage::ROLE_ASSISTANT)
            ->where('created_at', '>=', $from)
            ->selectRaw('coalesce(sum(input_tokens), 0) as input, coalesce(sum(output_tokens), 0) as output, coalesce(sum(cache_read_tokens), 0) as cache_read, coalesce(sum(cache_write_tokens), 0) as cache_write')
            ->toBase()
            ->first();

        $prices = config('assistant.prices');
        $cost = ((int) $tokens->input * $prices['input']
            + (int) $tokens->output * $prices['output']
            + (int) $tokens->cache_read * $prices['cache_read']
            + (int) $tokens->cache_write * $prices['cache_write']) / 1_000_000;

        return [
            'messages' => (int) ($asked->messages ?? 0),
            'activeUsers' => (int) ($asked->users ?? 0),
            'estimatedCost' => '$'.number_format($cost, 2),
        ];
    }

    /**
     * The settings as the page and the audit read them, the refused topics
     * one per line as the page's box shows them.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(AssistantSetting $settings): array
    {
        return [
            ...$settings->only([
                'enabled', 'name', 'instructions', 'tone', 'length', 'effort',
                'read_sales', 'read_projects', 'read_payments', 'read_schedules', 'read_backlog', 'allow_quotation_letters',
                'disclaimer', 'daily_limit', 'keep_history_days',
            ]),
            'refused_topics' => implode("\n", $settings->refusedTopicList()),
        ];
    }
}
