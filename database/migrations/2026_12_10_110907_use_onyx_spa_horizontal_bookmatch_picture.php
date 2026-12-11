<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bookmatch's Horizontal gets another new picture, from Sir Mark: a backlit
 * brown onyx wall over the plunge pools of a spa, shown whole, its two
 * mirrored slabs meeting side by side. It is under a new file name so the
 * bucket and browsers fetch it afresh. The choice and each question's copy of
 * it (`detail_field_options`) still on yesterday's hall wall over a console
 * move to it; one uploaded on the Choices page stays. The new file has to be
 * in the public bucket first (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    private const SLUG = 'bookmatch-horizontal';

    private const FROM = 'question-choices/55775f7063bc2ffbd975845ff58f420a.jpg';

    private const TO = 'question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg';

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
