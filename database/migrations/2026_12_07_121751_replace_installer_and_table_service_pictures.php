<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New picture cards: Regray's own installers at work for Natural Stone &
 * Installation (the service type), Slab Supply and Installation, Installation
 * Only and Wall Cladding, and Regray's own tables for Center, Side and Dining
 * Tables (each under its name strip, as the cards print it). New file names,
 * so the bucket and browsers fetch them afresh. Only one still on its seeded
 * picture moves; one uploaded on the Services page stays. The new files have
 * to be in the public bucket first (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> Each one's picture, before and after, by slug. */
    private const SERVICE_TYPES = [
        'natural-stone-applications' => ['service-types/57faeda544588995f3679635c19dd11a.jpg', 'service-types/1c6adf1bd165b1b5ad883e30462769bf.jpg'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const SERVICES = [
        'slab-supply-and-installation' => ['services/e647f73fd39a4fe7ae69250f52e20f27.jpg', 'services/64fb67b1c8fa0a69ed993d28627728a3.jpg'],
        'installation-only' => ['services/a684c0cfe226e61d12a7f4599b13014a.jpg', 'services/fc2e54d4fad5db8e0abf6c17b74533c1.jpg'],
        'wall-cladding' => ['services/99d58b84fb4905287c379fb7327095ce.jpg', 'services/437101b1f0539c8121fb914f20150ad0.jpg'],
        'center-tables' => ['services/d9028a08dbff268ae2245c69878c85a4.jpg', 'services/0aca87b67f26b4ae20215d450f9b9d2e.jpg'],
        'side-tables' => ['services/84fe6a9ad1054a56195c3336fba8401f.jpg', 'services/78d7916de5d2169ee25b193e41b620d5.jpg'],
        'dining-tables' => ['services/14adea14197c6b2deb01db66446d5979.jpg', 'services/70dde8c5d3bc2ccd872c11554910b30f.jpg'],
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
