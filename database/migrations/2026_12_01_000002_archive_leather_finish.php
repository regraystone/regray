<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leather and Leathered are the same finish, so only Leathered is offered.
 * Leather is archived (the soft delete its Products page uses), not
 * deleted: an inquiry that chose it still reads it (InquiryStone::finish()
 * includes archived finishes).
 */
return new class extends Migration
{
    private const NAME = 'Leather';

    public function up(): void
    {
        DB::table('finishes')->where('name', self::NAME)->whereNull('deleted_at')->update(['deleted_at' => now()]);
    }

    public function down(): void
    {
        DB::table('finishes')->where('name', self::NAME)->whereNotNull('deleted_at')->update(['deleted_at' => null]);
    }
};
