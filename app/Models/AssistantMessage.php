<?php

namespace App\Models;

use App\Enums\AssistantMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One message of an AI Assistant chat: what the person asked (`user`), or the
 * assistant's reply (`assistant`) with the lookups it made (tools(), as their
 * chips say them) and where its figures came from (sources()).
 *
 * A reply is saved as it arrives (`streaming`) and ends `complete`,
 * `stopped` (the person stopped it; what had arrived is kept) or `failed`.
 * Its tokens are kept for the cost estimate on AI Settings.
 *
 * @property int $id
 * @property int $assistant_conversation_id
 * @property string $role
 * @property string $text
 * @property AssistantMessageStatus $status
 * @property-read Collection<int, AssistantMessageTool> $tools
 * @property-read Collection<int, AssistantMessageSource> $sources
 * @property string|null $stop_reason
 * @property string|null $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $cache_read_tokens
 * @property int $cache_write_tokens
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable([
    'assistant_conversation_id', 'role', 'text', 'status', 'stop_reason', 'model',
    'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens',
])]
class AssistantMessage extends Model
{
    public const ROLE_USER = 'user';

    public const ROLE_ASSISTANT = 'assistant';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => AssistantMessageStatus::class,
        ];
    }

    /** @return HasMany<AssistantMessageTool, $this> */
    public function tools(): HasMany
    {
        return $this->hasMany(AssistantMessageTool::class)->orderBy('position');
    }

    /** @return HasMany<AssistantMessageSource, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(AssistantMessageSource::class)->orderBy('position');
    }

    /**
     * Replace the reply's chips and sources with these, in order.
     *
     * @param  list<array{label: string}>  $tools
     * @param  list<array<string, mixed>>  $sources
     */
    public function keepLookups(array $tools, array $sources): void
    {
        $this->tools()->delete();
        $this->sources()->delete();

        foreach (array_values($tools) as $position => $tool) {
            $this->tools()->create(['position' => $position, 'label' => mb_substr($tool['label'], 0, 200)]);
        }

        foreach (array_values($sources) as $position => $source) {
            $this->sources()->create([
                'position' => $position,
                'kind' => (string) $source['kind'],
                'title' => mb_substr((string) $source['title'], 0, 200),
                'reference' => $source['reference'] ?? null,
            ]);
        }
    }

    /** @return BelongsTo<AssistantConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }
}
