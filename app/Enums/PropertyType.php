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

    /**
     * Its picture card on the Inquire page (the name printed in), on the
     * public disk; committed, and uploaded with scripts/upload-catalog-images.sh.
     */
    public function thumbnailPath(): string
    {
        return match ($this) {
            self::Residential => 'property-types/5575c7accd804d74ee1521c346b490a2.jpg',
            self::Commercial => 'property-types/c6808a409eb2a450369a061fb9952d1f.jpg',
        };
    }
}
