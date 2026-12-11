<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * How the AI Assistant behaves, what it may read and its limits: the admin's
 * AI Settings page. One row, made with the defaults the first time it is
 * read (current()). The topics it must decline are rows of their own
 * (refusedTopics()).
 *
 * @property int $id
 * @property bool $enabled
 * @property string $name
 * @property string $instructions
 * @property string $tone friendly, professional or concise
 * @property string $length short, balanced or detailed
 * @property string $effort low, medium or high
 * @property bool $read_sales
 * @property bool $read_projects
 * @property bool $read_payments
 * @property bool $read_schedules
 * @property bool $read_backlog
 * @property bool $allow_quotation_letters Whether it drafts and changes quotation letters (for sales).
 * @property string $disclaimer
 * @property int $daily_limit User messages per person per day, on the studio's clock.
 * @property int $keep_history_days
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'enabled', 'name', 'instructions', 'tone', 'length', 'effort',
    'read_sales', 'read_projects', 'read_payments', 'read_schedules', 'read_backlog', 'allow_quotation_letters',
    'disclaimer', 'daily_limit', 'keep_history_days', 'updated_by',
])]
class AssistantSetting extends Model
{
    public const TONES = ['friendly', 'professional', 'concise'];

    public const LENGTHS = ['short', 'balanced', 'detailed'];

    public const EFFORTS = ['low', 'medium', 'high'];

    public const KEEP_HISTORY_DAYS = [30, 90, 365];

    public const DEFAULTS = [
        'enabled' => true,
        'name' => 'Regray Assistant',
        'instructions' => 'You help Regray’s sales team and management understand the business: sales, projects, collections, schedules and the backlog. Look the figures up fresh for every answer, say where they came from, and never guess a number.',
        'tone' => 'friendly',
        'length' => 'balanced',
        'effort' => 'medium',
        'read_sales' => true,
        'read_projects' => true,
        'read_payments' => true,
        'read_schedules' => true,
        'read_backlog' => true,
        'allow_quotation_letters' => true,
        'disclaimer' => 'AI answers can be wrong. Check figures before sharing them with a client.',
        'daily_limit' => 100,
        'keep_history_days' => 365,
    ];

    /** The topics it declines until the admin changes them. */
    public const DEFAULT_REFUSED_TOPICS = [
        'Legal or tax advice',
        'Personal or HR matters about staff',
        'Predicting when a client will pay',
    ];

    /** At most this many topics, each at most TOPIC_LENGTH characters. */
    public const MAX_REFUSED_TOPICS = 20;

    public const TOPIC_LENGTH = 200;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'read_sales' => 'boolean',
            'read_projects' => 'boolean',
            'read_payments' => 'boolean',
            'read_schedules' => 'boolean',
            'read_backlog' => 'boolean',
            'allow_quotation_letters' => 'boolean',
            'daily_limit' => 'integer',
            'keep_history_days' => 'integer',
        ];
    }

    /** The settings, made with the defaults the first time. */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first() ?? DB::transaction(function (): self {
            $settings = static::query()->create(self::DEFAULTS);
            $settings->keepRefusedTopics(self::DEFAULT_REFUSED_TOPICS);

            return $settings;
        });
    }

    /** @return HasMany<AssistantRefusedTopic, $this> */
    public function refusedTopics(): HasMany
    {
        return $this->hasMany(AssistantRefusedTopic::class)->orderBy('position');
    }

    /** @return list<string> the topics it declines, in order */
    public function refusedTopicList(): array
    {
        return array_values($this->refusedTopics()->get(['topic'])->map(fn (AssistantRefusedTopic $topic): string => $topic->topic)->all());
    }

    /**
     * Replace the topics it declines with these, in order.
     *
     * @param  list<string>  $topics
     */
    public function keepRefusedTopics(array $topics): void
    {
        $this->refusedTopics()->delete();

        foreach ($topics as $position => $topic) {
            $this->refusedTopics()->create(['position' => $position, 'topic' => $topic]);
        }
    }

    /**
     * The topics typed one per line, trimmed, with blank and repeated lines dropped.
     *
     * @return list<string>
     */
    public static function topicsFromLines(string $lines): array
    {
        return array_values(collect(preg_split('/\R/', $lines) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->unique(fn (string $line): string => mb_strtolower($line))
            ->all());
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
