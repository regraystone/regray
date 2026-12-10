<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bookmatch's Vertical gets another new picture, from Sir Mark: a backlit
 * onyx wall two storeys high in a hall, shown whole, its two mirrored slabs
 * meeting halfway. It is under a new file name so
 * the bucket and browsers fetch it afresh. The choice and each question's
 * copy of it (`detail_field_options`) still on yesterday's bedroom wall move
 * to it; one uploaded on the Choices page stays. The new file has to be in
 * the public bucket first (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const SLUG = 'bookmatch-vertical';

    private const FROM = 'question-choices/0ed63a3149377ae29354b06ee1568429.jpg';

    private const TO = 'question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg';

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
            $choice = DB::table('choices')->where('slug', self::SLUG)->select('id');

            DB::table('choices')->where('slug', self::SLUG)->where('thumbnail_path', $from)->update(['thumbnail_path' => $to]);
            DB::table('detail_field_options')->whereIn('choice_id', $choice)->where('thumbnail_path', $from)->update(['thumbnail_path' => $to]);
        });
    }
};
