<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Bookmatch (Wall Cladding, Reception Area) is asked with picture cards: its
 * Vertical and Horizontal choices get Regray's own walls as pictures (a wall
 * opened side by side, a backlit wall) and No bookmatch an icon card in the
 * style of Other Customized Furniture's (two plain slabs side by side), so the
 * question turns to cards (DetailField::asksWithPictures()), each with its
 * name under its picture, and Custom layout gets the pencil card the other
 * custom choices have. Only a choice still without a picture gets one: one
 * uploaded on the Choices page stays.
 *
 * Each question keeps its own copy of the choices it lists
 * (`detail_field_options`, which Choice::mirror() keeps in step), and the
 * Inquire page reads those, so each copy gets the picture too, again only
 * where it has none. The files have to be in the public
 * bucket (scripts/upload-catalog-images.sh).
 */
return new class extends Migration
{
    /** @var array<string, string> Each choice's picture, by slug. */
    private const PICTURES = [
        'no-bookmatch' => 'question-choices/2d5ea04b119eac0cd3fd1b753c4b745d.jpg',
        'bookmatch-vertical' => 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg',
        'bookmatch-horizontal' => 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg',
    ];

    public function up(): void
    {
        foreach (self::PICTURES as $slug => $picture) {
            DB::table('choices')->where('slug', $slug)->whereNull('thumbnail_path')->update(['thumbnail_path' => $picture]);
            $this->options($slug)->whereNull('thumbnail_path')->update(['thumbnail_path' => $picture]);
        }
    }

    public function down(): void
    {
        foreach (self::PICTURES as $slug => $picture) {
            DB::table('choices')->where('slug', $slug)->where('thumbnail_path', $picture)->update(['thumbnail_path' => null]);
            $this->options($slug)->where('thumbnail_path', $picture)->update(['thumbnail_path' => null]);
        }
    }

    /** The questions' copies of the choice with this slug. */
    private function options(string $slug): Builder
    {
        return DB::table('detail_field_options')->whereIn('choice_id', DB::table('choices')->where('slug', $slug)->select('id'));
    }
};
