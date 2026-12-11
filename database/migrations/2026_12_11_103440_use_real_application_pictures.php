<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inquire's application cards get Regray's own photos in place of the
 * generated ones: Countertop and Backsplash, Flooring, Staircase, Kitchen
 * Islands, Lavatories and Reception Area, and a sharper, wider shot of the
 * installer at the onyx wall for Wall Cladding, each under its name strip as
 * the other cards have it. New file names, so the bucket and browsers fetch
 * them afresh. Only one still on its seeded picture moves; one uploaded on the
 * Services page stays. The new files have to be in the public bucket first
 * (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> Each application's picture, before and after, by slug. */
    private const PICTURES = [
        'countertop-backsplash' => ['services/217f8ec455fd584413c8edcaaaad7770.jpg', 'services/c471ff2270c5c6934a9d18f7e99db8ed.jpg'],
        'flooring' => ['services/2314b09f06f45f97f9232ee8f8891c84.jpg', 'services/42a12804c4303ab20150f1f4b8c1e8b5.jpg'],
        'staircase' => ['services/2b488aa71f9c42285b95e6bca9806924.jpg', 'services/d81a5eff6ba245d47602555429958d2e.jpg'],
        'kitchen-islands' => ['services/c0bf915e7d0bf2ff40415e4d52011cf9.jpg', 'services/cbf72af723b932686c16ea0cf90a71de.jpg'],
        'lavatories' => ['services/b5bc5286a9659a7ce0780f5d035fb440.jpg', 'services/009da6cf949e84bfa93b329c1e4f7609.jpg'],
        'wall-cladding' => ['services/437101b1f0539c8121fb914f20150ad0.jpg', 'services/aaf31cf58b31da89ffefd40b437b40bb.jpg'],
        'reception-area' => ['services/ace8dd384d630ba58483faefcfa4a3e2.jpg', 'services/fc2710b1a5ed9941edd9cacf66ed470d.jpg'],
    ];

    public function up(): void
    {
        $this->swap(0, 1);
    }

    public function down(): void
    {
        $this->swap(1, 0);
    }

    /** Moves each application on picture `$from` to picture `$to` (0: before, 1: after). */
    private function swap(int $from, int $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            foreach (self::PICTURES as $slug => $paths) {
                DB::table('services')->where('slug', $slug)->where('thumbnail_path', $paths[$from])->update(['thumbnail_path' => $paths[$to]]);
            }
        });
    }
};
