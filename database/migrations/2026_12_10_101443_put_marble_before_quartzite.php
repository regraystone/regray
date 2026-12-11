<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Marble comes before Quartzite, from Sir Mark: on Inquire's stone types and
 * everywhere else the types are listed in their order. The two swap places,
 * only where Quartzite is still ahead of Marble, then the stones are
 * renumbered type by type, as StoneSeeder lists them, so Marble's stones come
 * before Quartzite's too. A new database gets the order from
 * data/stones.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->putFirst('marble', 'quartzite');
    }

    public function down(): void
    {
        $this->putFirst('quartzite', 'marble');
    }

    /** Swaps the two types' places when `$second` is ahead of `$first`. */
    private function putFirst(string $first, string $second): void
    {
        $orders = DB::table('stone_types')->whereIn('slug', [$first, $second])->pluck('sort_order', 'slug');

        if (! isset($orders[$first], $orders[$second]) || $orders[$first] < $orders[$second]) {
            return;
        }

        DB::transaction(function () use ($first, $second, $orders): void {
            DB::table('stone_types')->where('slug', $first)->update(['sort_order' => $orders[$second]]);
            DB::table('stone_types')->where('slug', $second)->update(['sort_order' => $orders[$first]]);

            $stones = DB::table('stones')
                ->join('stone_types', 'stone_types.id', '=', 'stones.stone_type_id')
                ->orderBy('stone_types.sort_order')
                ->orderBy('stones.sort_order')
                ->orderBy('stones.id')
                ->pluck('stones.id');

            foreach ($stones as $order => $id) {
                DB::table('stones')->where('id', $id)->update(['sort_order' => $order]);
            }
        });
    }
};
