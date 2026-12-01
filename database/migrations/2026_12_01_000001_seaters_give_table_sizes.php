<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Number of seaters says each table's size, width x length, in place of
 * about how many square metres it is ("12 – 1.2m x 2.8m"), and Dining
 * Tables says it seats 6 to 24 (any number past 12 through Custom number).
 *
 * Only a note or a line still as it was seeded is changed: one an admin has
 * rewritten stays.
 */
return new class extends Migration
{
    /** @var array<int, array{0: string, 1: string}> Each seaters suggestion's note, before and after, by its number. */
    private const NOTES = [
        '6' => ['approx. 1.6 sqm', '0.9m x 1.8m'],
        '8' => ['approx. 2.2 sqm', '1.0m x 2.2m'],
        '12' => ['approx. 3.3 sqm', '1.2m x 2.8m'],
    ];

    private const OLD_FEATURE = 'Dining tables for 2 to 12 seaters';

    private const NEW_FEATURE = 'Dining tables for 6 to 24 seaters';

    public function up(): void
    {
        $this->write(fn (array $note): array => [$note[0], $note[1]], self::OLD_FEATURE, self::NEW_FEATURE);
    }

    public function down(): void
    {
        $this->write(fn (array $note): array => [$note[1], $note[0]], self::NEW_FEATURE, self::OLD_FEATURE);
    }

    /**
     * @param  Closure(array{0: string, 1: string}): array{0: string, 1: string}  $direction  The note to find, and what it becomes.
     */
    private function write(Closure $direction, string $fromFeature, string $toFeature): void
    {
        $seaters = DB::table('detail_fields')->where('slug', 'seaters')->value('id');

        if ($seaters !== null) {
            foreach (self::NOTES as $slug => $note) {
                [$from, $to] = $direction($note);

                DB::table('detail_field_options')
                    ->where('detail_field_id', $seaters)
                    ->where('is_suggestion', true)
                    ->where('slug', (string) $slug)
                    ->where('description', $from)
                    ->update(['description' => $to]);
            }
        }

        DB::table('service_features')
            ->whereIn('service_id', DB::table('services')->where('slug', 'dining-tables')->select('id'))
            ->where('text', $fromFeature)
            ->update(['text' => $toFeature]);
    }
};
