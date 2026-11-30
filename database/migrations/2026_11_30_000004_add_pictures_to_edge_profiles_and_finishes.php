<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Edge profiles and finishes have a picture (`thumbnail_path`, on the public
 * disk under edge-profiles/ and finishes/), so the Inquire page asks them
 * with picture cards, as it does a table's shape, and their admin pages take
 * an upload. One without a picture (the "advise me" choices) shows an icon.
 *
 * A database already in use gets the seeded pictures here, by name, where it
 * has none; a new one gets them from EdgeProfileSeeder and StoneSeeder
 * (data/stones.php). The files are committed under storage/app/public/ and
 * go to the bucket with scripts/upload-catalog-images.sh.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const EDGE_PROFILES = [
        'Reverse Chamfer' => 'edge-profiles/ec709d82c202237b59b57152ae50cf30.jpg',
        'Full Bullnose' => 'edge-profiles/407c1704e46cb697d7cbc1f27a273d47.jpg',
        'Double Bullnose' => 'edge-profiles/d0629d53e72721ba28ceb5318318562e.jpg',
        'Half Bullnose' => 'edge-profiles/b45373c5a73dbedeeb5d840c10687bd3.jpg',
        'Straight Edge' => 'edge-profiles/83de65b205dcc8e05f79f1f6152b370f.jpg',
        'Half Bevel' => 'edge-profiles/90339c66b7a9c33c98e01cd369e3c3ff.jpg',
        'Full Bevel' => 'edge-profiles/169369fedcebaaab531011f599f3c13b.jpg',
    ];

    /** @var array<string, string> */
    private const FINISHES = [
        'Flamed' => 'finishes/0a7874163b9bb432cedeb6ee8fd54a35.jpg',
        'Flamed + Brushed' => 'finishes/dd1928aa7f63f00888a2548635c43efa.jpg',
        'Natural' => 'finishes/95062a68545ff8126ecb0965fd29fb12.jpg',
        'Brushed' => 'finishes/a6dd50ef8d87197c3f830cd69ff94a35.jpg',
        'Honed' => 'finishes/0e61ecb690cee735846c8b7f9c33b3b3.jpg',
        'Natural Split' => 'finishes/54be78a7d00da17fa5a57550affcfc79.jpg',
        'Polished' => 'finishes/5e681a06e036c85715877aa103e3514b.jpg',
        'Leathered' => 'finishes/feb1e8b2fc86fc867522ae1782c845f3.jpg',
        'Leather' => 'finishes/74e9b05f76613a3be8dcf3471f04394f.jpg',
        'Tumbled' => 'finishes/cc7c25403e9310248ec75def9694ed67.jpg',
    ];

    public function up(): void
    {
        foreach (['edge_profiles' => self::EDGE_PROFILES, 'finishes' => self::FINISHES] as $table => $pictures) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('thumbnail_path', 255)->nullable();
            });

            foreach ($pictures as $name => $path) {
                DB::table($table)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->whereNull('thumbnail_path')->update(['thumbnail_path' => $path]);
            }
        }
    }

    public function down(): void
    {
        foreach (['edge_profiles', 'finishes'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('thumbnail_path');
            });
        }
    }
};
