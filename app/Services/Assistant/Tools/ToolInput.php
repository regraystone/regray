<?php

namespace App\Services\Assistant\Tools;

use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reading a lookup's input, which comes from the model: every value is
 * checked here before a query uses it, and a bad one is a
 * ToolInputException the model reads and can correct.
 */
final class ToolInput
{
    /** @param array<string, mixed> $input */
    public static function date(array $input, string $key, bool $endOfDay = false): CarbonImmutable
    {
        $value = $input[$key] ?? null;

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new ToolInputException("`{$key}` must be a date like 2026-12-01.");
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, ScheduleService::timezone());
        } catch (Throwable) {
            $date = false;
        }

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new ToolInputException("`{$key}` is not a real date: {$value}.");
        }

        return $endOfDay ? $date->endOfDay() : $date->startOfDay();
    }

    /** @param array<string, mixed> $input */
    public static function optionalDate(array $input, string $key, bool $endOfDay = false): ?CarbonImmutable
    {
        return ($input[$key] ?? null) === null ? null : self::date($input, $key, $endOfDay);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function span(array $input, int $maxDays): array
    {
        $from = self::date($input, 'from');
        $to = self::date($input, 'to', endOfDay: true);

        if ($to->lessThan($from)) {
            throw new ToolInputException('`to` must not be before `from`.');
        }

        if ($from->diffInDays($to) > $maxDays) {
            throw new ToolInputException("Ask for at most {$maxDays} days at a time.");
        }

        return [$from, $to];
    }

    /** @param array<string, mixed> $input */
    public static function limit(array $input, int $default, int $max): int
    {
        $value = $input['limit'] ?? $default;

        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            throw new ToolInputException('`limit` must be a whole number.');
        }

        return max(1, min($max, (int) $value));
    }

    /** @param array<string, mixed> $input */
    public static function text(array $input, string $key, int $maxLength = 100): ?string
    {
        $value = $input[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new ToolInputException("`{$key}` must be text.");
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $allowed
     */
    public static function choice(array $input, string $key, array $allowed, ?string $default = null): ?string
    {
        $value = $input[$key] ?? $default;

        if ($value !== null && ! in_array($value, $allowed, true)) {
            throw new ToolInputException("`{$key}` must be one of: ".implode(', ', $allowed).'.');
        }

        return $value;
    }

    /** A date as people read it: "Dec 9, 2026". */
    public static function day(?CarbonImmutable $date): ?string
    {
        return $date?->setTimezone(ScheduleService::timezone())->format('M j, Y');
    }

    /** A date and time as people read it: "Wed, Dec 9, 2026, 10:00 AM". */
    public static function moment(?CarbonImmutable $date): ?string
    {
        return $date?->setTimezone(ScheduleService::timezone())->format('D, M j, Y, g:i A');
    }

    /**
     * A strict input schema: every property listed and required, nothing else
     * allowed (optional ones are nullable).
     *
     * @param  array<string, array<string, mixed>>  $properties
     * @return array{type: 'object', properties: array<string, array<string, mixed>>, required: list<string>, additionalProperties: false}
     */
    public static function schema(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
