<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One person's chat with the AI Assistant. Only its owner opens, renames,
 * pins or deletes it; nobody else reads it, the admin included.
 *
 * Kept for as long as AI Settings says (`keep_history_days`), counted from its
 * last message; `model:prune` deletes it after that, its messages with it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property Carbon|null $pinned_at
 * @property Carbon $last_message_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['user_id', 'title', 'pinned_at', 'last_message_at'])]
class AssistantConversation extends Model
{
    use Prunable;

    public const TITLE_LENGTH = 60;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'pinned_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AssistantMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class)->orderBy('id');
    }

    /** The chats past the history AI Settings keeps. */
    public function prunable(): Builder
    {
        return static::query()->where(
            'last_message_at',
            '<',
            now()->subDays(AssistantSetting::current()->keep_history_days),
        );
    }

    /**
     * A title from the first thing asked: its first line, cut at a word near
     * TITLE_LENGTH characters.
     */
    public static function titleFrom(string $text): string
    {
        $line = trim((string) strtok(trim($text), "\n"));

        if (mb_strlen($line) <= self::TITLE_LENGTH) {
            return $line === '' ? 'New chat' : $line;
        }

        $cut = mb_substr($line, 0, self::TITLE_LENGTH);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > 20 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:').'…';
    }
}
