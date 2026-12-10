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
        'bookmatch-horizontal' => 'question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg',
        'bookmatch-vertical' => 'question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg',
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

    // Their first pictures, which the next migration replaces.
    expect(bookmatchPictures())->toBe([...$seeded, 'bookmatch-horizontal' => 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg', 'bookmatch-vertical' => 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg'])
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

/** The migration that gives Vertical and Horizontal their new walls. */
function newBookmatchPicturesMigration(): object
{
    return require database_path('migrations/2026_12_09_133423_replace_bookmatch_pictures.php');
}

/** @return list<string|null> A choice's picture, then its questions' copies'. */
function bookmatchPictureEverywhere(string $slug): array
{
    $choice = Choice::query()->where('slug', $slug)->sole();

    return [$choice->thumbnail_path, ...DetailFieldOption::query()->where('choice_id', $choice->id)->pluck('thumbnail_path')->unique()->values()->all()];
}

it('moves Vertical and Horizontal from their first pictures to the new walls, on the library and the questions, and back', function (): void {
    // Vertical and Horizontal as they were before today's pictures.
    onyxSpaHorizontalMigration()->down();
    doubleHeightVerticalMigration()->down();
    newBookmatchPicturesMigration()->down();

    expect(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/84c8451c4f355987370ae5b30132c11f.jpg', 'question-choices/84c8451c4f355987370ae5b30132c11f.jpg'])
        ->and(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg', 'question-choices/38c33fdfdd73b333f6795d85a48a3b10.jpg']);

    newBookmatchPicturesMigration()->up();

    expect(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/0ed63a3149377ae29354b06ee1568429.jpg', 'question-choices/0ed63a3149377ae29354b06ee1568429.jpg'])
        ->and(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/55775f7063bc2ffbd975845ff58f420a.jpg', 'question-choices/55775f7063bc2ffbd975845ff58f420a.jpg']);
});

it('leaves a Vertical or Horizontal picture uploaded on the Choices page alone', function (): void {
    $vertical = Choice::query()->where('slug', 'bookmatch-vertical')->sole();
    $vertical->update(['thumbnail_path' => 'question-choices/mine.jpg']);
    $vertical->mirror();
    onyxSpaHorizontalMigration()->down();
    doubleHeightVerticalMigration()->down();
    newBookmatchPicturesMigration()->down();

    newBookmatchPicturesMigration()->up();

    expect(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/mine.jpg', 'question-choices/mine.jpg'])
        ->and(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/55775f7063bc2ffbd975845ff58f420a.jpg', 'question-choices/55775f7063bc2ffbd975845ff58f420a.jpg']);
});

/** The migration that gives Vertical the two-storey hall wall. */
function doubleHeightVerticalMigration(): object
{
    return require database_path('migrations/2026_12_10_101656_use_double_height_vertical_bookmatch_picture.php');
}

it('moves Vertical from the bedroom wall to the two-storey hall wall, on the library and the questions, and back, leaving Horizontal', function (): void {
    doubleHeightVerticalMigration()->down();

    expect(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/0ed63a3149377ae29354b06ee1568429.jpg', 'question-choices/0ed63a3149377ae29354b06ee1568429.jpg']);

    doubleHeightVerticalMigration()->up();

    expect(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg', 'question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg'])
        ->and(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg', 'question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg']);
});

it('leaves a Vertical picture uploaded on the Choices page alone when giving it the hall wall', function (): void {
    $vertical = Choice::query()->where('slug', 'bookmatch-vertical')->sole();
    $vertical->update(['thumbnail_path' => 'question-choices/mine.jpg']);
    $vertical->mirror();

    doubleHeightVerticalMigration()->up();

    expect(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/mine.jpg', 'question-choices/mine.jpg']);
});

/** The migration that gives Horizontal the onyx spa wall. */
function onyxSpaHorizontalMigration(): object
{
    return require database_path('migrations/2026_12_10_110907_use_onyx_spa_horizontal_bookmatch_picture.php');
}

it('moves Horizontal from the hall wall to the onyx spa wall, on the library and the questions, and back, leaving Vertical', function (): void {
    onyxSpaHorizontalMigration()->down();

    expect(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/55775f7063bc2ffbd975845ff58f420a.jpg', 'question-choices/55775f7063bc2ffbd975845ff58f420a.jpg']);

    onyxSpaHorizontalMigration()->up();

    expect(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg', 'question-choices/ae4b26383a5ef8b7e46d7bfe69088698.jpg'])
        ->and(bookmatchPictureEverywhere('bookmatch-vertical'))->toBe(['question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg', 'question-choices/0abd3d7ec2dc77b1ec77a01841ec47b8.jpg']);
});

it('leaves a Horizontal picture uploaded on the Choices page alone when giving it the spa wall', function (): void {
    $horizontal = Choice::query()->where('slug', 'bookmatch-horizontal')->sole();
    $horizontal->update(['thumbnail_path' => 'question-choices/mine.jpg']);
    $horizontal->mirror();

    onyxSpaHorizontalMigration()->up();

    expect(bookmatchPictureEverywhere('bookmatch-horizontal'))->toBe(['question-choices/mine.jpg', 'question-choices/mine.jpg']);
});
