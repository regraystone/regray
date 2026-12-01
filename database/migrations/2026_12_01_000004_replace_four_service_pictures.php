<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New picture cards for Natural Stone & Installation (the service type),
 * Slab Supply and Installation, Installation Only and Wall Cladding, under
 * new file names so the bucket and browsers fetch them afresh. Only one
 * still on its seeded picture moves; one uploaded on the Services page
 * stays. The new files have to be in the public bucket
 * (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> Each one's picture, before and after, by slug. */
    private const SERVICE_TYPES = [
        'natural-stone-applications' => ['service-types/87cbeb66a2e523c304b9b3a9853f00f1.jpg', 'service-types/57faeda544588995f3679635c19dd11a.jpg'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const SERVICES = [
        'slab-supply-and-installation' => ['services/383c825563c528213e72b7f4ab8502bb.jpg', 'services/e647f73fd39a4fe7ae69250f52e20f27.jpg'],
        'installation-only' => ['services/0ef7e967b8a1ad34cb1a195f38ed35fe.jpg', 'services/a684c0cfe226e61d12a7f4599b13014a.jpg'],
        'wall-cladding' => ['services/05f49bf7506ed6e0c2e98c915c369e48.jpg', 'services/99d58b84fb4905287c379fb7327095ce.jpg'],
    ];

    public function up(): void
    {
        $this->swap(0, 1);
    }

    public function down(): void
    {
        $this->swap(1, 0);
    }

    /** Moves each one on picture `$from` to picture `$to` (0: before, 1: after). */
    private function swap(int $from, int $to): void
    {
        foreach (['service_types' => self::SERVICE_TYPES, 'services' => self::SERVICES] as $table => $pictures) {
            foreach ($pictures as $slug => $paths) {
                DB::table($table)->where('slug', $slug)->where('thumbnail_path', $paths[$from])->update(['thumbnail_path' => $paths[$to]]);
            }
        }
    }
};
