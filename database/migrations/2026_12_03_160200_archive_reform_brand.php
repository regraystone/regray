<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reform is no longer one of Regray's brands. It is archived, as Archive on
 * the Brands page does, not deleted: gone from every page a brand is read on,
 * while an inquiry that chose it still reads it (Inquiry::brands() includes
 * archived brands). It had no stones or furniture of its own.
 */
return new class extends Migration
{
    private const SLUG = 'reform';

    public function up(): void
    {
        DB::table('brands')->where('slug', self::SLUG)->whereNull('archived_at')->update(['archived_at' => now()]);
    }

    public function down(): void
    {
        DB::table('brands')->where('slug', self::SLUG)->whereNotNull('archived_at')->update(['archived_at' => null]);
    }
};
