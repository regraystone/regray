<?php

namespace App\Services\QuotationLetter;

/**
 * A quotation letter's sums, worked out with bcmath from its items and fees,
 * never stored and never left to the AI Assistant to add up. An item's total
 * is its discounted price, or else its unit price, times its quantity; an
 * item with no price has no total and adds nothing.
 *
 * It works on the letter's data (QuotationLetterRules), so a saved letter
 * and the editor's unsaved preview add up the same way. Totals are by
 * position: `items[area][item]`, `areas[area]`.
 *
 * @phpstan-import-type LetterData from QuotationLetterRules
 */
final class QuotationLetterTotals
{
    /**
     * @param  list<list<numeric-string|null>>  $items
     * @param  list<numeric-string>  $areas
     * @param  numeric-string  $grandTotal
     */
    private function __construct(
        public readonly array $items,
        public readonly array $areas,
        public readonly string $grandTotal,
    ) {}

    /** @param LetterData $data */
    public static function of(array $data): self
    {
        $items = [];
        $areas = [];
        $grand = '0.00';

        foreach ($data['areas'] as $area) {
            $subtotal = '0.00';
            $totals = [];

            foreach ($area['items'] as $item) {
                $total = self::itemTotal($item['discounted_price'] ?? $item['unit_price'], $item['quantity']);
                $totals[] = $total;
                $subtotal = bcadd($subtotal, $total ?? '0', 2);
            }

            $items[] = $totals;
            $areas[] = $subtotal;
            $grand = bcadd($grand, $subtotal, 2);
        }

        if (! $data['delivery_is_free'] && $data['delivery_fee'] !== null) {
            $grand = bcadd($grand, self::number($data['delivery_fee']), 2);
        }

        if ($data['hauling_fee'] !== null) {
            $grand = bcadd($grand, self::number($data['hauling_fee']), 2);
        }

        return new self($items, $areas, $grand);
    }

    /**
     * Price × quantity, or null with no price.
     *
     * @return numeric-string|null
     */
    public static function itemTotal(?string $price, string $quantity): ?string
    {
        return $price === null ? null : bcmul(self::number($price), self::number($quantity), 2);
    }

    /** "200,000.00", as the letters write money; empty for none. */
    public static function money(?string $amount): string
    {
        if ($amount === null) {
            return '';
        }

        [$whole, $cents] = explode('.', bcadd(self::number($amount), '0', 2));

        return number_format((int) $whole).'.'.$cents;
    }

    /** "1", "2.5": a quantity without trailing zeros. */
    public static function quantity(string $quantity): string
    {
        return str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
    }

    /** @return numeric-string */
    private static function number(string $value): string
    {
        return is_numeric($value) ? $value : '0';
    }
}
