<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bookmatch's Vertical and Horizontal get new pictures, from Sir Mark: a
 * backlit bedroom wall from floor to ceiling, and a backlit hall wall over a
 * console. Each is under a new file name so the bucket and browsers fetch it
 * afresh. The choice and each question's copy of it (`detail_field_options`)
 * still on its old picture move to the new one; one uploaded on the Choices
 * page stays. The new files have to be in the public bucket first
 * (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, array{from: string, to: string}> Each choice's old and new picture, by slug. */
    private const PICTURES = [
        'bookmatch-vertical' => [
            'from' => 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg',
            'to' => 'question-choices/0ed63a3149377ae29354b06ee1568429.jpg',
        ],
        'bookmatch-horizontal' => [
            'from' => 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg',
            'to' => 'question-choices/55775f7063bc2ffbd975845ff58f420a.jpg',
        ],
    ];

    public function up(): void
    {
        foreach (self::PICTURES as $slug => $picture) {
            $this->move($slug, $picture['from'], $picture['to']);
        }
    }

    public function down(): void
    {
        foreach (self::PICTURES as $slug => $picture) {
            $this->move($slug, $picture['to'], $picture['from']);
        }
    }

    private function move(string $slug, string $from, string $to): void
    {
        DB::transaction(function () use ($slug, $from, $to): void {
            $choice = DB::table('choices')->where('slug', $slug)->select('id');

            DB::table('choices')->where('slug', $slug)->where('thumbnail_path', $from)->update(['thumbnail_path' => $to]);
            DB::table('detail_field_options')->whereIn('choice_id', $choice)->where('thumbnail_path', $from)->update(['thumbnail_path' => $to]);
        });
    }
};
