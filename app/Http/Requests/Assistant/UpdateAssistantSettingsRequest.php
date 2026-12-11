<?php

namespace App\Http\Requests\Assistant;

use App\Models\AssistantSetting;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The admin's AI Settings form. */
class UpdateAssistantSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'name' => ['required', 'string', 'max:60'],
            'instructions' => ['required', 'string', 'max:4000'],
            'tone' => ['required', Rule::in(AssistantSetting::TONES)],
            'length' => ['required', Rule::in(AssistantSetting::LENGTHS)],
            'effort' => ['required', Rule::in(AssistantSetting::EFFORTS)],
            'read_sales' => ['required', 'boolean'],
            'read_projects' => ['required', 'boolean'],
            'read_payments' => ['required', 'boolean'],
            'read_schedules' => ['required', 'boolean'],
            'read_backlog' => ['required', 'boolean'],
            'allow_quotation_letters' => ['required', 'boolean'],
            // Typed one per line; each line becomes a row (AssistantSetting::topicsFromLines()).
            'refused_topics' => ['present', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $topics = AssistantSetting::topicsFromLines((string) $value);

                if (count($topics) > AssistantSetting::MAX_REFUSED_TOPICS) {
                    $fail('List at most '.AssistantSetting::MAX_REFUSED_TOPICS.' topics.');
                } elseif (collect($topics)->contains(fn (string $topic): bool => mb_strlen($topic) > AssistantSetting::TOPIC_LENGTH)) {
                    $fail('Keep each topic under '.AssistantSetting::TOPIC_LENGTH.' characters.');
                }
            }],
            'disclaimer' => ['present', 'nullable', 'string', 'max:200'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'keep_history_days' => ['required', 'integer', Rule::in(AssistantSetting::KEEP_HISTORY_DAYS)],
        ];
    }

    /** @return array<string, mixed> the settings row's own values */
    public function settings(): array
    {
        return [
            ...collect($this->validated())->except('refused_topics')->all(),
            'disclaimer' => (string) $this->validated('disclaimer'),
        ];
    }

    /** @return list<string> */
    public function refusedTopics(): array
    {
        return AssistantSetting::topicsFromLines((string) $this->validated('refused_topics'));
    }
}
