<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Faer Ambienti is back. It was archived on production's Brands page on
 * 5 December by mistake (Reform was the one to go), and the page has no way
 * to bring an archived brand back. Archiving only stamped `archived_at`, so
 * clearing it restores the brand with its products and details as they were.
 */
return new class extends Migration
{
    private const SLUG = 'faer';

    public function up(): void
    {
        DB::table('brands')->where('slug', self::SLUG)->whereNotNull('archived_at')->update(['archived_at' => null]);
    }

    public function down(): void
    {
        DB::table('brands')->where('slug', self::SLUG)->whereNull('archived_at')->update(['archived_at' => now()]);
    }
};
