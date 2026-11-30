<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Service types and services (applications and furniture pieces among them)
 * have a picture (`thumbnail_path`, on the public disk under service-types/
 * and services/), so "What do you need?" on the Inquire page asks them with
 * picture cards, and their admin pages take an upload. The pictures have the
 * name printed in. One without a picture shows an icon.
 *
 * A database already in use gets the seeded pictures here, by slug, where it
 * has none; a new one gets them from ServiceTypeSeeder and ServiceSeeder
 * (data/services.php). The files are committed under storage/app/public/ and
 * go to the bucket with scripts/upload-catalog-images.sh.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const SERVICE_TYPES = [
        'natural-stone-applications' => 'service-types/87cbeb66a2e523c304b9b3a9853f00f1.jpg',
        'custom-stone-furniture' => 'service-types/5083ada50b6a538621c91765824c8426.jpg',
    ];

    /** @var array<string, string> */
    private const SERVICES = [
        'slab-supply-only' => 'services/2db0a08da50d228bfb108f91912de337.jpg',
        'slab-supply-and-installation' => 'services/383c825563c528213e72b7f4ab8502bb.jpg',
        'installation-only' => 'services/0ef7e967b8a1ad34cb1a195f38ed35fe.jpg',
        'countertop-backsplash' => 'services/217f8ec455fd584413c8edcaaaad7770.jpg',
        'wall-cladding' => 'services/05f49bf7506ed6e0c2e98c915c369e48.jpg',
        'flooring' => 'services/2314b09f06f45f97f9232ee8f8891c84.jpg',
        'staircase' => 'services/2b488aa71f9c42285b95e6bca9806924.jpg',
        'kitchen-islands' => 'services/c0bf915e7d0bf2ff40415e4d52011cf9.jpg',
        'lavatories' => 'services/b5bc5286a9659a7ce0780f5d035fb440.jpg',
        'reception-area' => 'services/ace8dd384d630ba58483faefcfa4a3e2.jpg',
        'center-tables' => 'services/d9028a08dbff268ae2245c69878c85a4.jpg',
        'side-tables' => 'services/84fe6a9ad1054a56195c3336fba8401f.jpg',
        'dining-tables' => 'services/14adea14197c6b2deb01db66446d5979.jpg',
    ];

    public function up(): void
    {
        foreach (['service_types' => self::SERVICE_TYPES, 'services' => self::SERVICES] as $table => $pictures) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('thumbnail_path', 255)->nullable();
            });

            foreach ($pictures as $slug => $path) {
                DB::table($table)->where('slug', $slug)->whereNull('thumbnail_path')->update(['thumbnail_path' => $path]);
            }
        }
    }

    public function down(): void
    {
        foreach (['service_types', 'services'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('thumbnail_path');
            });
        }
    }
};
