<?php

use App\Models\Choice;
use App\Models\DetailField;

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

it('asks Bookmatch with picture cards: Vertical and Horizontal pictured, Custom layout a custom card', function (): void {
    expect(bookmatchPictures())->toBe([
        'bookmatch-custom' => null,
        'bookmatch-horizontal' => 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg',
        'bookmatch-vertical' => 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg',
        'no-bookmatch' => null,
    ])
        ->and(Choice::query()->where('slug', 'bookmatch-custom')->value('is_custom'))->toBeTrue()
        ->and(DetailField::query()->where('slug', 'bookmatch')->sole()->asksWithPictures())->toBeTrue();

    foreach (array_filter(bookmatchPictures()) as $path) {
        expect(storage_path("app/public/{$path}"))->toBeFile();
    }
});

it('gives a database in use the same pictures, only where a choice has none, and takes back only those', function (): void {
    $seeded = bookmatchPictures();
    Choice::query()->where('slug', 'like', 'bookmatch-%')->update(['thumbnail_path' => null]);
    Choice::query()->where('slug', 'bookmatch-horizontal')->update(['thumbnail_path' => 'question-choices/mine.jpg']);

    bookmatchPicturesMigration()->up();

    expect(Choice::query()->where('slug', 'bookmatch-vertical')->value('thumbnail_path'))->toBe($seeded['bookmatch-vertical'])
        // One uploaded on the Choices page stays.
        ->and(Choice::query()->where('slug', 'bookmatch-horizontal')->value('thumbnail_path'))->toBe('question-choices/mine.jpg');

    bookmatchPicturesMigration()->down();

    expect(Choice::query()->where('slug', 'bookmatch-vertical')->value('thumbnail_path'))->toBeNull()
        ->and(Choice::query()->where('slug', 'bookmatch-horizontal')->value('thumbnail_path'))->toBe('question-choices/mine.jpg');
});
