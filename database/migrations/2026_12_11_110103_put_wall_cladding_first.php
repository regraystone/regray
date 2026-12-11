<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wall Cladding comes first among Inquire's applications, ahead of Countertop
 * and Backsplash. The two swap places, only where Countertop and Backsplash is
 * still ahead. A new database gets the order from data/services.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->putFirst('wall-cladding', 'countertop-backsplash');
    }

    public function down(): void
    {
        $this->putFirst('countertop-backsplash', 'wall-cladding');
    }

    /** Swaps the two services' places when `$second` is ahead of `$first`. */
    private function putFirst(string $first, string $second): void
    {
        $orders = DB::table('services')->whereIn('slug', [$first, $second])->pluck('sort_order', 'slug');

        if (! isset($orders[$first], $orders[$second]) || $orders[$first] < $orders[$second]) {
            return;
        }

        DB::transaction(function () use ($first, $second, $orders): void {
            DB::table('services')->where('slug', $first)->update(['sort_order' => $orders[$second]]);
            DB::table('services')->where('slug', $second)->update(['sort_order' => $orders[$first]]);
        });
    }
};
