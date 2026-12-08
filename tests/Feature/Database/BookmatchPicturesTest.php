<?php

use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;

/** Whether the Inquire page asks Bookmatch with picture cards: what its own options say. */
function bookmatchAskedWithPictures(): bool
{
    return DetailField::query()->where('slug', 'bookmatch')->sole()->asksWithPictures();
}

/** The migration that gives Bookmatch's Vertical and Horizontal their pictures. */
function bookmatchPicturesMigration(): object
{
    return require database_path('migrations/2026_12_08_000004_add_bookmatch_pictures.php');
}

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

it('turns Bookmatch to picture cards on a database in use, where the questions hold their own copies', function (): void {
    $seeded = bookmatchPictures();
    // As a database in use has them: no pictures, in the library or on the question's copies.
    $choices = Choice::query()->where('slug', 'like', '%bookmatch%')->select('id');
    Choice::query()->where('slug', 'like', '%bookmatch%')->update(['thumbnail_path' => null]);
    DetailFieldOption::query()->whereIn('choice_id', $choices)->update(['thumbnail_path' => null]);

    expect(bookmatchAskedWithPictures())->toBeFalse();

    bookmatchPicturesMigration()->up();

    expect(bookmatchPictures())->toBe($seeded)
        ->and(bookmatchAskedWithPictures())->toBeTrue();

    bookmatchPicturesMigration()->down();

    expect(bookmatchAskedWithPictures())->toBeFalse();
});

it('leaves a picture uploaded on the Choices page alone, in the library and on the question', function (): void {
    $horizontal = Choice::query()->where('slug', 'bookmatch-horizontal')->sole();
    $horizontal->update(['thumbnail_path' => 'question-choices/mine.jpg']);
    $horizontal->mirror();

    bookmatchPicturesMigration()->down();
    bookmatchPicturesMigration()->up();

    expect($horizontal->refresh()->thumbnail_path)->toBe('question-choices/mine.jpg')
        ->and(DetailFieldOption::query()->where('choice_id', $horizontal->id)->pluck('thumbnail_path')->unique()->values()->all())->toBe(['question-choices/mine.jpg']);
});
