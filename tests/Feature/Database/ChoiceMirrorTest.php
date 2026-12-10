<?php

use App\Models\Choice;
use App\Models\DetailField;
use App\Models\DetailFieldOption;

/*
 * A question's option that lists a library choice (`choice_id`) keeps its own
 * copy of that choice's name, description, picture and flags, which the
 * Inquire page reads. Choice::mirror() keeps the copies in step on every
 * save; these checks catch a write that went around it.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
});

/**
 * Every copy that no longer matches its choice, as "option id: field".
 *
 * @return list<string>
 */
function choiceCopiesOutOfStep(): array
{
    $shape = DetailField::query()->where('slug', DetailField::TABLE_SHAPE)->value('id');
    $choices = Choice::query()->get()->keyBy('id');
    $drift = [];

    foreach (DetailFieldOption::query()->whereNotNull('choice_id')->get() as $option) {
        $choice = $choices[$option->choice_id];
        $expected = [
            'name' => $choice->name,
            'description' => $choice->description,
            'thumbnail_path' => $choice->thumbnail_path,
            'is_custom' => $choice->is_custom,
            'is_advisory' => $choice->is_advisory,
            'links_to_stone' => $choice->links_to_stone,
            'is_active' => $choice->is_active && $choice->archived_at === null,
            'size_kind' => $option->detail_field_id === $shape ? $choice->size_kind : null,
        ];

        foreach ($expected as $field => $value) {
            if ($option->{$field} !== $value) {
                $drift[] = "{$option->id}: {$field}";
            }
        }

        if ($choice->archived_at !== null && $option->archived_at === null) {
            $drift[] = "{$option->id}: archived_at";
        }
    }

    return $drift;
}

it('seeds every option that lists a choice as a true copy of it', function (): void {
    expect(DetailFieldOption::query()->whereNotNull('choice_id')->exists())->toBeTrue()
        ->and(choiceCopiesOutOfStep())->toBe([]);
});

it('carries a choice\'s change to every option listing it', function (): void {
    $choice = Choice::query()->whereHas('options')->firstOrFail();

    $choice->update(['name' => 'Renamed choice', 'description' => 'New words', 'thumbnail_path' => 'question-choices/renamed.jpg']);

    expect(DetailFieldOption::query()->where('choice_id', $choice->id)->pluck('name')->unique()->all())->toBe(['Renamed choice'])
        ->and(choiceCopiesOutOfStep())->toBe([]);
});

it('notices a copy changed around Choice::mirror()', function (): void {
    $option = DetailFieldOption::query()->whereNotNull('choice_id')->firstOrFail();

    DetailFieldOption::query()->whereKey($option->id)->update(['name' => 'Edited behind its back']);

    expect(choiceCopiesOutOfStep())->toBe(["{$option->id}: name"]);
});
