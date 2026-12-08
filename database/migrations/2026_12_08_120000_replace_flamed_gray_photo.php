<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Flamed - Gray gets a new photo, under a new file name so the bucket and
 * browsers fetch it afresh. A stone, stone type or gallery photo still on the
 * old one moves to it; a photo uploaded on the Products page stays. The new
 * file has to be in the public bucket first (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const FROM = 'stones/b41794810d418d62053929c013f184b0.jpg';

    private const TO = 'stones/9ab60300c55587b73a1c5eb740c10ee9.jpg';

    /** @var array<string, string> Each table holding a stone photo, and its column. */
    private const COLUMNS = [
        'stones' => 'thumbnail_path',
        'stone_types' => 'thumbnail_path',
        'stone_images' => 'path',
    ];

    public function up(): void
    {
        $this->move(self::FROM, self::TO);
    }

    public function down(): void
    {
        $this->move(self::TO, self::FROM);
    }

    private function move(string $from, string $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            foreach (self::COLUMNS as $table => $column) {
                DB::table($table)->where($column, $from)->update([$column => $to]);
            }
        });
    }
};
