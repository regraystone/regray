<?php

use App\Models\Choice;
use App\Models\DetailField;

/** @return array<string, string|null> Bookmatch's choices' pictures, by slug. */
function bookmatchPictures(): array
{
    return Choice::query()->where('slug', 'like', '%bookmatch%')->orderBy('slug')->pluck('thumbnail_path', 'slug')->all();
}

beforeEach(function (): void {
    seedInquiryCatalog();
});

it('asks Bookmatch with picture cards: Vertical and Horizontal photos, No bookmatch an icon card, Custom layout a custom card', function (): void {
    expect(bookmatchPictures())->toBe([
        'bookmatch-custom' => null,
        'bookmatch-horizontal' => 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg',
        'bookmatch-vertical' => 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg',
        'no-bookmatch' => 'question-choices/2d5ea04b119eac0cd3fd1b753c4b745d.jpg',
    ])
        ->and(Choice::query()->where('slug', 'bookmatch-custom')->value('is_custom'))->toBeTrue()
        ->and(DetailField::query()->where('slug', 'bookmatch')->sole()->asksWithPictures())->toBeTrue();

    foreach (array_filter(bookmatchPictures()) as $path) {
        expect(storage_path("app/public/{$path}"))->toBeFile();
    }
});
