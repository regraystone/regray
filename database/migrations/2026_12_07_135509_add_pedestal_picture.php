<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pedestal gets a picture card like the other furniture services: a stone
 * pedestal with the name printed in the white strip under it, the same font
 * and size as theirs. Pedestal is no longer in the seeders, so this is for a
 * database that still has it, and only where it has no picture: one uploaded
 * on the Services page stays. The file has to be in the public bucket
 * (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const SLUG = 'pedestal';

    private const PICTURE = 'services/a65ae5c32bdbc4de79da464b2fe6454a.jpg';

    public function up(): void
    {
        DB::table('services')->where('slug', self::SLUG)->whereNull('thumbnail_path')->update(['thumbnail_path' => self::PICTURE]);
    }

    public function down(): void
    {
        DB::table('services')->where('slug', self::SLUG)->where('thumbnail_path', self::PICTURE)->update(['thumbnail_path' => null]);
    }
};
