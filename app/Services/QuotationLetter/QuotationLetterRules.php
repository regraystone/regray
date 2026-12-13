<?php

namespace App\Services\QuotationLetter;

use App\Enums\DocumentType;
use App\Models\QuotationLetter;
use App\Models\QuotationLetterArea;
use App\Models\QuotationLetterFee;
use App\Models\QuotationLetterItem;
use App\Models\QuotationLetterStone;
use App\Models\User;
use App\Services\QuotationApprovalRequests;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The whole letter as the editor's form and the AI Assistant's save lookup
 * send it, and the one set of rules both are checked against. A save always
 * sends every field and every line, so there is no partial update to merge.
 *
 * A letter belongs to an inquiry, so what it points at is checked against
 * that inquiry: an area's project and its photo (one of the inquiry's image
 * attachments, or a photo uploaded for it under photoFolder()).
 *
 * The owner it names is sent as `owner_id`, one of the studio's active
 * owners, with the landline typed for them. Their name, cellular number and
 * email (`owner`) are never sent: they are read from the owner's account
 * (normalize()) and copied onto the letter when it is saved, so a later
 * change to the account leaves a letter already sent as it was.
 *
 * @phpstan-type ItemData array{kind: string, description: string, remarks: string|null, unit_price: string|null, discounted_price: string|null, quantity: string, unit: string}
 * @phpstan-type StoneData array{stone_id: int|null, name: string, origin: string|null, size: string|null, thickness: string|null}
 * @phpstan-type AreaData array{project_id: int|null, name: string, photo_file_id: int|null, photo_path: string|null, stones: list<StoneData>, items: list<ItemData>}
 * @phpstan-type FeeData array{label: string, note: string|null, amount: string|null, text: string|null}
 * @phpstan-type OwnerData array{name: string, cellular: string|null, email: string}
 * @phpstan-type LetterData array{to_name: string, title: string|null, first_name: string, subject: string, letter_date: string, location: string, opening_message: string, prepared_by: list<string>, owner_id: int|null, owner_landline: string|null, owner: OwnerData|null, areas: list<AreaData>, fees: list<FeeData>}
 */
final class QuotationLetterRules
{
    /** Where photos uploaded for an inquiry's letters are kept, on config('quotation-letters.disk'). */
    public static function photoFolder(int $inquiryId): string
    {
        return "quotation-letters/photos/{$inquiryId}";
    }

    /**
     * The users a letter may name as its owner: active owners.
     *
     * @return EloquentBuilder<User>
     */
    public static function owners(): EloquentBuilder
    {
        return QuotationApprovalRequests::owners();
    }

    /** The landline `$ownerId`'s letters gave last, for a new letter (or a new owner) to start from. */
    public static function lastLandline(?int $ownerId): ?string
    {
        return $ownerId === null ? null : QuotationLetter::query()
            ->where('owner_id', $ownerId)
            ->whereNotNull('owner_landline')
            ->latest('updated_at')
            ->latest('id')
            ->value('owner_landline');
    }

    /** @return array<string, mixed> */
    public static function rules(int $inquiryId): array
    {
        $limits = config('quotation-letters.limits');
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'to_name' => ['required', 'string', 'max:150'],
            'title' => ['nullable', 'string', Rule::in(QuotationLetter::TITLES)],
            'first_name' => ['required', 'string', 'max:80'],
            'subject' => ['required', 'string', 'max:200'],
            'letter_date' => ['required', 'date_format:Y-m-d'],
            'location' => ['required', 'string', 'max:200'],
            'opening_message' => ['required', 'string', 'max:2000'],
            'prepared_by' => ['present', 'array', 'max:'.$limits['preparers']],
            'prepared_by.*' => ['required', 'string', 'max:120'],
            'owner_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (! self::owners()->whereKey($value)->exists()) {
                    $fail('Choose one of the studio\'s owners.');
                }
            }],
            'owner_landline' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'areas' => ['present', 'array', 'max:'.$limits['areas']],
            'areas.*' => ['array:project_id,name,photo_file_id,photo_path,stones,items'],
            'areas.*.project_id' => ['nullable', 'integer', Rule::exists('inquiry_projects', 'id')->where('inquiry_id', $inquiryId)],
            'areas.*.name' => ['required', 'string', 'max:120'],
            'areas.*.photo_file_id' => ['nullable', 'integer', Rule::exists('inquiry_files', 'id')->where(fn (Builder $file) => $file
                ->where('inquiry_id', $inquiryId)
                ->where('document_type', DocumentType::ClientAttachment->value)
                ->where('mime_type', 'like', 'image/%')
                ->whereNull('deleted_at'))],
            'areas.*.photo_path' => ['nullable', 'string', 'prohibits:areas.*.photo_file_id', 'regex:#^'.preg_quote(self::photoFolder($inquiryId), '#').'/[A-Za-z0-9]{40}\.(jpg|png|webp)$#'],
            'areas.*.stones' => ['present', 'array', 'max:'.$limits['stones']],
            'areas.*.stones.*' => ['array:stone_id,name,origin,size,thickness'],
            'areas.*.stones.*.stone_id' => ['nullable', 'integer', Rule::exists('stones', 'id')],
            'areas.*.stones.*.name' => ['required', 'string', 'max:120'],
            'areas.*.stones.*.origin' => ['nullable', 'string', 'max:120'],
            'areas.*.stones.*.size' => ['nullable', 'string', 'max:120'],
            'areas.*.stones.*.thickness' => ['nullable', 'string', 'max:120'],
            'areas.*.items' => ['present', 'array', 'max:'.$limits['items']],
            'areas.*.items.*' => ['array:kind,description,remarks,unit_price,discounted_price,quantity,unit'],
            'areas.*.items.*.kind' => ['required', 'string', Rule::in(QuotationLetterItem::KINDS)],
            'areas.*.items.*.description' => ['required', 'string', 'max:200'],
            'areas.*.items.*.remarks' => ['nullable', 'string', 'max:200'],
            'areas.*.items.*.unit_price' => $money,
            'areas.*.items.*.discounted_price' => $money,
            'areas.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'areas.*.items.*.unit' => ['required', 'string', 'max:30'],
            'fees' => ['present', 'array', 'max:'.$limits['fees']],
            'fees.*' => ['array:label,note,amount,text'],
            'fees.*.label' => ['required', 'string', 'max:80'],
            'fees.*.note' => ['nullable', 'string', 'max:120'],
            'fees.*.amount' => $money,
            'fees.*.text' => ['nullable', 'string', 'max:40', 'prohibits:fees.*.amount'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'areas.*.photo_file_id.exists' => 'Choose one of this inquiry\'s photos.',
            'areas.*.photo_path.regex' => 'Upload the photo again.',
            'areas.*.photo_path.prohibits' => 'A project has one photo: a project photo or an upload.',
            'areas.*.project_id.exists' => 'That project is not on this inquiry.',
            'fees.*.text.prohibits' => 'A fee has an amount or a word (such as FREE), not both.',
            'owner_landline.regex' => 'Use digits, spaces, +, - and brackets only.',
            'owner_landline.max' => 'Keep the landline to 30 characters.',
        ];
    }

    /**
     * A saved letter in the shape a save takes, as the editor starts from,
     * the AI Assistant reads it and its PDF is written from it.
     *
     * @return LetterData
     */
    public static function fromLetter(QuotationLetter $letter): array
    {
        $letter->loadMissing(['preparers', 'areas.stones', 'areas.items', 'fees']);

        return [
            'to_name' => $letter->to_name,
            'title' => $letter->title,
            'first_name' => $letter->first_name,
            'subject' => $letter->subject,
            'letter_date' => $letter->letter_date->format('Y-m-d'),
            'location' => $letter->location,
            'opening_message' => $letter->opening_message,
            'prepared_by' => array_values($letter->preparers->pluck('name')->all()),
            'owner_id' => $letter->owner_id,
            'owner_landline' => $letter->owner_landline,
            // As copied when it was saved, even if the account has changed since.
            'owner' => $letter->owner_name === null ? null : [
                'name' => $letter->owner_name,
                'cellular' => $letter->owner_cellular,
                'email' => (string) $letter->owner_email,
            ],
            'areas' => array_values($letter->areas->map(fn (QuotationLetterArea $area): array => [
                'project_id' => $area->inquiry_project_id,
                'name' => $area->name,
                'photo_file_id' => $area->photo_file_id,
                'photo_path' => $area->photo_path,
                'stones' => array_values($area->stones->map(fn (QuotationLetterStone $stone): array => [
                    'stone_id' => $stone->stone_id,
                    'name' => $stone->name,
                    'origin' => $stone->origin,
                    'size' => $stone->size,
                    'thickness' => $stone->thickness,
                ])->all()),
                'items' => array_values($area->items->map(fn (QuotationLetterItem $item): array => [
                    'kind' => $item->kind,
                    'description' => $item->description,
                    'remarks' => $item->remarks,
                    'unit_price' => $item->unit_price,
                    'discounted_price' => $item->discounted_price,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                ])->all()),
            ])->all()),
            'fees' => array_values($letter->fees->map(fn (QuotationLetterFee $fee): array => [
                'label' => $fee->label,
                'note' => $fee->note,
                'amount' => $fee->amount,
                'text' => $fee->text,
            ])->all()),
        ];
    }

    /**
     * Checks a whole letter from anywhere but a form request (the AI
     * Assistant's lookup), trimming its text first as a request would.
     *
     * @param  array<string, mixed>  $input
     * @return LetterData
     *
     * @throws ValidationException
     */
    public static function validate(array $input, int $inquiryId): array
    {
        return self::normalize(Validator::make(self::trim($input), self::rules($inquiryId), self::messages())->validate());
    }

    /**
     * The validated letter in one shape: text trimmed (blank optional text
     * null), money and quantities as decimal strings, lists in order.
     *
     * @param  array<string, mixed>  $data
     * @return LetterData
     */
    public static function normalize(array $data): array
    {
        $list = fn (mixed $value): array => is_array($value) ? array_values($value) : [];
        $ownerId = isset($data['owner_id']) && is_numeric($data['owner_id']) ? (int) $data['owner_id'] : null;

        return [
            'to_name' => self::text($data['to_name'] ?? null) ?? '',
            'title' => self::text($data['title'] ?? null),
            'first_name' => self::text($data['first_name'] ?? null) ?? '',
            'subject' => self::text($data['subject'] ?? null) ?? '',
            'letter_date' => (string) ($data['letter_date'] ?? ''),
            'location' => self::text($data['location'] ?? null) ?? '',
            'opening_message' => trim((string) ($data['opening_message'] ?? '')),
            'prepared_by' => array_values(array_filter(array_map(fn (mixed $name): ?string => self::text($name), $list($data['prepared_by'] ?? null)))),
            'owner_id' => $ownerId,
            'owner_landline' => self::text($data['owner_landline'] ?? null),
            'owner' => self::owner($ownerId),
            'areas' => array_map(fn (array $area): array => [
                'project_id' => isset($area['project_id']) ? (int) $area['project_id'] : null,
                'name' => self::text($area['name'] ?? null) ?? '',
                'photo_file_id' => isset($area['photo_file_id']) ? (int) $area['photo_file_id'] : null,
                'photo_path' => self::text($area['photo_path'] ?? null),
                'stones' => array_map(fn (array $stone): array => [
                    'stone_id' => isset($stone['stone_id']) ? (int) $stone['stone_id'] : null,
                    'name' => self::text($stone['name'] ?? null) ?? '',
                    'origin' => self::text($stone['origin'] ?? null),
                    'size' => self::text($stone['size'] ?? null),
                    'thickness' => self::text($stone['thickness'] ?? null),
                ], $list($area['stones'] ?? null)),
                'items' => array_map(fn (array $item): array => [
                    'kind' => (string) $item['kind'],
                    'description' => self::text($item['description'] ?? null) ?? '',
                    'remarks' => self::text($item['remarks'] ?? null),
                    'unit_price' => self::decimal($item['unit_price'] ?? null),
                    'discounted_price' => self::decimal($item['discounted_price'] ?? null),
                    'quantity' => self::decimal($item['quantity'] ?? null) ?? '1.00',
                    'unit' => self::text($item['unit'] ?? null) ?? '',
                ], $list($area['items'] ?? null)),
            ], $list($data['areas'] ?? null)),
            'fees' => array_map(fn (array $fee): array => [
                'label' => self::text($fee['label'] ?? null) ?? '',
                'note' => self::text($fee['note'] ?? null),
                'amount' => self::decimal($fee['amount'] ?? null),
                'text' => self::text($fee['text'] ?? null),
            ], $list($data['fees'] ?? null)),
        ];
    }

    /**
     * The letter's shape for the AI Assistant's save lookup: every field
     * required and nothing else allowed. The lookup is not strict (its
     * nullable fields would pass the API's limit for strict schemas), so
     * validate() checks what comes back.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $money = ['type' => ['number', 'null']];
        $object = fn (array $properties, string $description = ''): array => array_filter([
            'type' => 'object',
            'description' => $description,
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ], fn (mixed $value): bool => $value !== '');

        return $object([
            'to_name' => ['type' => 'string', 'description' => 'The client\'s full name, as on the To: line and under CONFORME.'],
            'title' => ['anyOf' => [['type' => 'string', 'enum' => QuotationLetter::TITLES], ['type' => 'null']], 'description' => 'Ms. or Mr.; null until the person says which. Never guess it from the name.'],
            'first_name' => ['type' => 'string', 'description' => 'As in "Dear Ms. Brie,".'],
            'subject' => ['type' => 'string'],
            'letter_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD.'],
            'location' => ['type' => 'string'],
            'opening_message' => ['type' => 'string', 'description' => 'The paragraph after "Dear ...". One paragraph per line.'],
            'prepared_by' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The names on the By: line: the assigned sales person first, then the technical person.'],
            'owner_id' => ['type' => ['integer', 'null'], 'description' => 'The owner who signs under BEST REGARDS and whose cellular number and email go in the contact sentence: the id of one of the owners get_quotation_letter lists in `owners`. Keep the id the letter gave; null for none. Their name, cellular number and email come from their account (`owner`, never sent).'],
            'owner_landline' => ['type' => ['string', 'null'], 'description' => 'The landline for the contact sentence, as the person gives it, like (02) 8123 4567. Never make one up.'],
            'areas' => ['type' => 'array', 'description' => 'One per project of the inquiry, in order: its inspiration photo and stone cards, then its price table "STONE SUPPLY AND FABRICATION COST (NAME)" with its own subtotal; a row of the cost summary.', 'items' => $object([
                'project_id' => ['type' => ['integer', 'null'], 'description' => 'Keep the id the letter gave; null for an area added by hand.'],
                'name' => ['type' => 'string', 'description' => 'The project, like Kitchen Area or Exterior Cladding.'],
                'photo_file_id' => ['type' => ['integer', 'null'], 'description' => 'Keep the id the letter gave (one of the project\'s photos); null for none.'],
                'photo_path' => ['type' => ['string', 'null'], 'description' => 'Keep as given: a photo uploaded in the editor. Never make one up.'],
                'stones' => ['type' => 'array', 'description' => 'The project\'s stone cards, each with its photo from the stone.', 'items' => $object([
                    'stone_id' => ['type' => ['integer', 'null'], 'description' => 'Keep the id the letter gave; null for a stone not in the catalogue (no photo).'],
                    'name' => ['type' => 'string'],
                    'origin' => ['type' => ['string', 'null']],
                    'size' => ['type' => ['string', 'null'], 'description' => 'Like 3.26 x 2.12 M (6.91 SQM).'],
                    'thickness' => ['type' => ['string', 'null'], 'description' => 'Like 18 MM.'],
                ])],
                'items' => ['type' => 'array', 'items' => $object([
                    'kind' => ['type' => 'string', 'enum' => QuotationLetterItem::KINDS],
                    'description' => ['type' => 'string'],
                    'remarks' => ['type' => ['string', 'null'], 'description' => 'Shown in red under the description, in brackets.'],
                    'unit_price' => [...$money, 'description' => 'In pesos; null until the person gives it. Never make up a price.'],
                    'discounted_price' => [...$money, 'description' => 'The price after discount; null when there is none.'],
                    'quantity' => ['type' => 'number'],
                    'unit' => ['type' => 'string', 'description' => 'Like slab, sqm, lot.'],
                ])],
            ])],
            'fees' => ['type' => 'array', 'description' => 'The cost summary\'s fees under the projects, added to the total.', 'items' => $object([
                'label' => ['type' => 'string', 'description' => 'Like Delivery Fee, Crating Fee, Mobilization and Lodging Fee.'],
                'note' => ['type' => ['string', 'null'], 'description' => 'In red after the label, like Iloilo City – Dropoff Area only.'],
                'amount' => [...$money, 'description' => 'In pesos; null with text, or until the person gives it. Never make up a fee.'],
                'text' => ['type' => ['string', 'null'], 'description' => 'Printed instead of an amount and adds nothing: FREE, Client Expense. Null with an amount.'],
            ])],
        ], 'The whole letter, every field and line, with the changes made.');
    }

    /**
     * An owner's name, cellular number and email, read from their account.
     *
     * @return OwnerData|null
     */
    public static function owner(?int $id): ?array
    {
        $owner = $id === null ? null : User::query()->find($id, ['id', 'name', 'email', 'cellular_number']);

        return $owner === null ? null : [
            'name' => $owner->name,
            'cellular' => $owner->cellular_number,
            'email' => $owner->email,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function trim(array $input): array
    {
        array_walk_recursive($input, function (mixed &$value): void {
            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }
        });

        return $input;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** A number as a decimal string with two places, or null. */
    private static function decimal(mixed $value): ?string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return is_float($value) ? number_format($value, 2, '.', '') : bcadd((string) $value, '0', 2);
    }
}
