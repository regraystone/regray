<?php

namespace App\Enums;

/**
 * Whether a back job is the studio's to fix (in scope: warranty work, straight
 * to logistics) or the client's to pay for (out of scope: quoted, approved and
 * paid first). The inquiry's sales handler decides, once.
 */
enum BackJobScope: string
{
    case InScope = 'in_scope';
    case OutOfScope = 'out_of_scope';

    public function label(): string
    {
        return match ($this) {
            self::InScope => 'In scope',
            self::OutOfScope => 'Out of scope',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
