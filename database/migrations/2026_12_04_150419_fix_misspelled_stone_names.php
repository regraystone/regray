<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two marbles were seeded misspelt: "Carara White" is Carrara White and
 * "Cippolino Ondualto II" is Cipollino Ondulato II. The name and the slug the
 * seeder made from it are both corrected, so StoneSeeder (which matches a
 * stone by its slug) updates the same row rather than adding a second one.
 * A row is skipped when it is missing or the corrected slug is already taken.
 */
return new class extends Migration
{
    /** @var array<string, array{name: string, slug: string}> */
    private const CORRECTIONS = [
        'carara-white' => ['name' => 'Carrara White', 'slug' => 'carrara-white'],
        'cippolino-ondualto-ii' => ['name' => 'Cipollino Ondulato II', 'slug' => 'cipollino-ondulato-ii'],
    ];

    /** @var array<string, string> */
    private const ORIGINAL_NAMES = [
        'carara-white' => 'Carara White',
        'cippolino-ondualto-ii' => 'Cippolino Ondualto II',
    ];

    public function up(): void
    {
        foreach (self::CORRECTIONS as $oldSlug => $correction) {
            $this->rename($oldSlug, $correction['slug'], $correction['name']);
        }
    }

    public function down(): void
    {
        foreach (self::CORRECTIONS as $oldSlug => $correction) {
            $this->rename($correction['slug'], $oldSlug, self::ORIGINAL_NAMES[$oldSlug]);
        }
    }

    private function rename(string $fromSlug, string $toSlug, string $name): void
    {
        if (DB::table('stones')->where('slug', $toSlug)->exists()) {
            return;
        }

        DB::table('stones')->where('slug', $fromSlug)->update([
            'slug' => $toSlug,
            'name' => $name,
            'updated_at' => now(),
        ]);
    }
};
