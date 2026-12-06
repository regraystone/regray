<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Other Customized Furniture gets a picture card like the other services: an
 * icon (a pencil and ruler: made to your design) with the name printed in,
 * the same font and size as theirs, in place of the plain icon whose name ran
 * over it on a phone. Only where it still has none: one uploaded on the
 * Services page stays. The file has to be in the public bucket
 * (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const SLUG = 'other-customized-furniture';

    private const PICTURE = 'services/0f23a091173762b006969e62417f6ca9.jpg';

    public function up(): void
    {
        DB::table('services')->where('slug', self::SLUG)->whereNull('thumbnail_path')->update(['thumbnail_path' => self::PICTURE]);
    }

    public function down(): void
    {
        DB::table('services')->where('slug', self::SLUG)->where('thumbnail_path', self::PICTURE)->update(['thumbnail_path' => null]);
    }
};
