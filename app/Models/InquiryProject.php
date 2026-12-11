<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\Fulfillment;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One project of an inquiry (a buffet cabinet, a kitchen, an exterior wall):
 * what it is for, its stones, the answers its service asked and the files
 * the client sent with it. An inquiry holds one to five, in `sort_order`
 * from 0; where they all go, when, and how far the inquiry has got are the
 * inquiry's.
 *
 * Its stones, answers, brands and attachments carry its `inquiry_id` too,
 * kept in step by a composite foreign key, so they are written with both.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int $sort_order
 * @property string $name
 * @property int|null $service_id What the client asked for.
 * @property int|null $application_id The application its service asks (Flooring…), null for none.
 * @property bool $brand_no_preference The client chose No preference for brands.
 * @property bool $stone_advice_requested Whether the client asked Regray to recommend a stone instead of choosing one.
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Inquiry $inquiry
 * @property-read Service|null $service
 * @property-read Service|null $application
 */
#[Fillable(['sort_order', 'name', 'service_id', 'application_id', 'brand_no_preference', 'stone_advice_requested', 'notes'])]
class InquiryProject extends Model
{
    protected function casts(): array
    {
        return [
            'brand_no_preference' => 'boolean',
            'stone_advice_requested' => 'boolean',
        ];
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * The application its service asks (Countertop and Backsplash, Flooring…),
     * itself a service row.
     *
     * @return BelongsTo<Service, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'application_id');
    }

    /**
     * What it is for, in one line: "Slab Supply and Installation · Flooring",
     * or the service alone. Null with no service.
     */
    public function serviceLabel(): ?string
    {
        if ($this->service === null) {
            return null;
        }

        return $this->application === null
            ? $this->service->name
            : "{$this->service->name} · {$this->application->name}";
    }

    /** Whether the team installs it, which needs the inquiry's address. Reads the service. */
    public function isInstalled(): bool
    {
        return $this->service?->fulfillment === Fulfillment::Installed;
    }

    /** @return HasMany<InquiryStone, $this> */
    public function stones(): HasMany
    {
        return $this->hasMany(InquiryStone::class)->orderBy('sort_order');
    }

    /**
     * The project-scope answers its service asked for, one per question.
     *
     * @return HasMany<InquiryDetailAnswer, $this>
     */
    public function detailAnswers(): HasMany
    {
        return $this->hasMany(InquiryDetailAnswer::class);
    }

    /**
     * The brands the client would like for it, when they named any; none when
     * they chose No preference.
     *
     * @return BelongsToMany<Brand, $this>
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'inquiry_brands')->orderBy('brands.sort_order');
    }

    /**
     * What the client sent with it.
     *
     * @return HasMany<InquiryFile, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(InquiryFile::class)->where('document_type', DocumentType::ClientAttachment)->orderBy('id');
    }
}
