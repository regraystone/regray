<?php

namespace App\Enums;

/**
 * Whether an inquiry's project is for a home or a business
 * (`inquiries.property_type`), asked of every service on the Inquire page.
 */
enum PropertyType: string
{
    case Residential = 'residential';
    case Commercial = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::Residential => 'Residential',
            self::Commercial => 'Commercial',
        };
    }
}
