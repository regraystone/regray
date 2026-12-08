<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A new picture card for Custom Stone Furniture (the service type): Regray's
 * own travertine table on its stacked round pedestal, in the showroom, under
 * the same name strip the old card printed. A new file name, so the bucket and
 * browsers fetch it afresh. Only one still on its seeded picture moves; one
 * uploaded on the Services page stays. The new file has to be in the public
 * bucket first (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const SLUG = 'custom-stone-furniture';

    private const BEFORE = 'service-types/5083ada50b6a538621c91765824c8426.jpg';

    private const AFTER = 'service-types/47b61b0db71fa70cdef099d22f50ece3.jpg';

    public function up(): void
    {
        DB::table('service_types')->where('slug', self::SLUG)->where('thumbnail_path', self::BEFORE)->update(['thumbnail_path' => self::AFTER]);
    }

    public function down(): void
    {
        DB::table('service_types')->where('slug', self::SLUG)->where('thumbnail_path', self::AFTER)->update(['thumbnail_path' => self::BEFORE]);
    }
};
