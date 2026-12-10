<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quotation letter for an inquiry, written on the studio's template
 * (resources/templates/quotation-letter.pdf). Drafted from the inquiry by the
 * AI Assistant, then changed through the chat or on the letter in its
 * editor; each save is a new `version`, its PDF written again.
 *
 * Totals are not stored: QuotationLetterTotals works them out from the items.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int|null $created_by
 * @property int|null $assistant_conversation_id
 * @property string $to_name
 * @property string|null $title Ms. or Mr., null until someone says which.
 * @property string $first_name
 * @property string $subject
 * @property CarbonImmutable $letter_date
 * @property string $location
 * @property string $opening_message
 * @property string|null $delivery_fee A decimal string; null until given.
 * @property bool $delivery_is_free
 * @property string|null $hauling_fee
 * @property int $version
 * @property string|null $pdf_path On config('quotation-letters.disk'); null only before its first save.
 * @property CarbonImmutable|null $rendered_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'inquiry_id', 'created_by', 'assistant_conversation_id',
    'to_name', 'title', 'first_name', 'subject', 'letter_date', 'location', 'opening_message',
    'delivery_fee', 'delivery_is_free', 'hauling_fee',
])]
class QuotationLetter extends Model
{
    public const TITLES = ['Ms.', 'Mr.'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'letter_date' => 'immutable_date',
            'delivery_fee' => 'decimal:2',
            'delivery_is_free' => 'boolean',
            'hauling_fee' => 'decimal:2',
            'version' => 'integer',
            'rendered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<AssistantConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }

    /** @return HasMany<QuotationLetterPreparer, $this> */
    public function preparers(): HasMany
    {
        return $this->hasMany(QuotationLetterPreparer::class)->orderBy('position');
    }

    /** @return HasMany<QuotationLetterStone, $this> */
    public function stones(): HasMany
    {
        return $this->hasMany(QuotationLetterStone::class)->orderBy('position');
    }

    /** @return HasMany<QuotationLetterArea, $this> */
    public function areas(): HasMany
    {
        return $this->hasMany(QuotationLetterArea::class)->orderBy('position');
    }

    /** "Ms. Brie", or "Brie" until someone says which. */
    public function salutation(): string
    {
        return trim(($this->title ?? '').' '.$this->first_name);
    }
}
