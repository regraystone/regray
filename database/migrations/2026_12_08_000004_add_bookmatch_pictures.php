<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bookmatch (Wall Cladding, Reception Area) is asked with picture cards: its
 * Vertical and Horizontal choices get Regray's own walls as pictures, so the
 * question turns to cards (DetailField::asksWithPictures()), each with its
 * name under its picture, and Custom layout gets the pencil card the other
 * custom choices have. Only a choice still without a picture gets one: one
 * uploaded on the Choices page stays. The files have to be in the public
 * bucket (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, string> Each choice's picture, by slug. */
    private const PICTURES = [
        'bookmatch-vertical' => 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg',
        'bookmatch-horizontal' => 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg',
    ];

    public function up(): void
    {
        foreach (self::PICTURES as $slug => $picture) {
            DB::table('choices')->where('slug', $slug)->whereNull('thumbnail_path')->update(['thumbnail_path' => $picture]);
        }
    }

    public function down(): void
    {
        foreach (self::PICTURES as $slug => $picture) {
            DB::table('choices')->where('slug', $slug)->where('thumbnail_path', $picture)->update(['thumbnail_path' => null]);
        }
    }
};
