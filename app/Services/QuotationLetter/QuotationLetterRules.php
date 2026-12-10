<?php

namespace App\Services\QuotationLetter;

use App\Models\QuotationLetter;
use App\Models\QuotationLetterArea;
use App\Models\QuotationLetterItem;
use App\Models\QuotationLetterStone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The whole letter as the editor's form and the AI Assistant's save lookup
 * send it, and the one set of rules both are checked against. A save always
 * sends every field and every line, so there is no partial update to merge.
 *
 * @phpstan-type ItemData array{kind: string, description: string, remarks: string|null, unit_price: string|null, discounted_price: string|null, quantity: string, unit: string}
 * @phpstan-type LetterData array{to_name: string, title: string|null, first_name: string, subject: string, letter_date: string, location: string, opening_message: string, prepared_by: list<string>, stones: list<array{stone_id: int|null, name: string, origin: string|null, size: string|null}>, areas: list<array{name: string, items: list<ItemData>}>, delivery_fee: string|null, delivery_is_free: bool, hauling_fee: string|null}
 */
final class QuotationLetterRules
{
    /** @return array<string, mixed> */
    public static function rules(): array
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
            'stones' => ['present', 'array', 'max:'.$limits['stones']],
            'stones.*' => ['array:stone_id,name,origin,size'],
            'stones.*.stone_id' => ['nullable', 'integer', Rule::exists('stones', 'id')],
            'stones.*.name' => ['required', 'string', 'max:120'],
            'stones.*.origin' => ['nullable', 'string', 'max:120'],
            'stones.*.size' => ['nullable', 'string', 'max:120'],
            'areas' => ['present', 'array', 'max:'.$limits['areas']],
            'areas.*' => ['array:name,items'],
            'areas.*.name' => ['required', 'string', 'max:120'],
            'areas.*.items' => ['present', 'array', 'max:'.$limits['items']],
            'areas.*.items.*' => ['array:kind,description,remarks,unit_price,discounted_price,quantity,unit'],
            'areas.*.items.*.kind' => ['required', 'string', Rule::in(QuotationLetterItem::KINDS)],
            'areas.*.items.*.description' => ['required', 'string', 'max:200'],
            'areas.*.items.*.remarks' => ['nullable', 'string', 'max:200'],
            'areas.*.items.*.unit_price' => $money,
            'areas.*.items.*.discounted_price' => $money,
            'areas.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'areas.*.items.*.unit' => ['required', 'string', 'max:30'],
            'delivery_fee' => $money,
            'delivery_is_free' => ['required', 'boolean'],
            'hauling_fee' => $money,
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
        $letter->loadMissing(['preparers', 'stones', 'areas.items']);

        return [
            'to_name' => $letter->to_name,
            'title' => $letter->title,
            'first_name' => $letter->first_name,
            'subject' => $letter->subject,
            'letter_date' => $letter->letter_date->format('Y-m-d'),
            'location' => $letter->location,
            'opening_message' => $letter->opening_message,
            'prepared_by' => array_values($letter->preparers->pluck('name')->all()),
            'stones' => array_values($letter->stones->map(fn (QuotationLetterStone $stone): array => [
                'stone_id' => $stone->stone_id,
                'name' => $stone->name,
                'origin' => $stone->origin,
                'size' => $stone->size,
            ])->all()),
            'areas' => array_values($letter->areas->map(fn (QuotationLetterArea $area): array => [
                'name' => $area->name,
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
            'delivery_fee' => $letter->delivery_fee,
            'delivery_is_free' => $letter->delivery_is_free,
            'hauling_fee' => $letter->hauling_fee,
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
    public static function validate(array $input): array
    {
        return self::normalize(Validator::make(self::trim($input), self::rules())->validate());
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

        return [
            'to_name' => self::text($data['to_name'] ?? null) ?? '',
            'title' => self::text($data['title'] ?? null),
            'first_name' => self::text($data['first_name'] ?? null) ?? '',
            'subject' => self::text($data['subject'] ?? null) ?? '',
            'letter_date' => (string) ($data['letter_date'] ?? ''),
            'location' => self::text($data['location'] ?? null) ?? '',
            'opening_message' => trim((string) ($data['opening_message'] ?? '')),
            'prepared_by' => array_values(array_filter(array_map(fn (mixed $name): ?string => self::text($name), $list($data['prepared_by'] ?? null)))),
            'stones' => array_map(fn (array $stone): array => [
                'stone_id' => isset($stone['stone_id']) ? (int) $stone['stone_id'] : null,
                'name' => self::text($stone['name'] ?? null) ?? '',
                'origin' => self::text($stone['origin'] ?? null),
                'size' => self::text($stone['size'] ?? null),
            ], $list($data['stones'] ?? null)),
            'areas' => array_map(fn (array $area): array => [
                'name' => self::text($area['name'] ?? null) ?? '',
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
            'delivery_fee' => self::decimal($data['delivery_fee'] ?? null),
            'delivery_is_free' => (bool) ($data['delivery_is_free'] ?? false),
            'hauling_fee' => self::decimal($data['hauling_fee'] ?? null),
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
            'stones' => ['type' => 'array', 'description' => 'One card per stone, with its photo from the stone.', 'items' => $object([
                'stone_id' => ['type' => ['integer', 'null'], 'description' => 'Keep the id the letter gave; null for a stone not in the catalogue (no photo).'],
                'name' => ['type' => 'string'],
                'origin' => ['type' => ['string', 'null']],
                'size' => ['type' => ['string', 'null']],
            ])],
            'areas' => ['type' => 'array', 'description' => 'Sections of the price table, each "STONE SUPPLY AND FABRICATION COST (NAME)" with its own subtotal.', 'items' => $object([
                'name' => ['type' => 'string', 'description' => 'Like KITCHEN or FLOORING.'],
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
            'delivery_fee' => [...$money, 'description' => 'Null until given; ignored when delivery_is_free.'],
            'delivery_is_free' => ['type' => 'boolean', 'description' => 'True to show FREE for delivery.'],
            'hauling_fee' => [...$money, 'description' => 'Null until given.'],
        ], 'The whole letter, every field and line, with the changes made.');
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
