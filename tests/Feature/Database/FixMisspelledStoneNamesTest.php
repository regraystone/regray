<?php

use App\Models\Stone;

beforeEach(function (): void {
    $this->migration = require database_path('migrations/2026_12_04_150419_fix_misspelled_stone_names.php');
});

test('corrects both marbles names and slugs, and going back restores them', function (): void {
    $carrara = Stone::factory()->create(['slug' => 'carara-white', 'name' => 'Carara White']);
    $cipollino = Stone::factory()->create(['slug' => 'cippolino-ondualto-ii', 'name' => 'Cippolino Ondualto II']);

    $this->migration->up();

    expect($carrara->fresh()->only('slug', 'name'))->toBe(['slug' => 'carrara-white', 'name' => 'Carrara White'])
        ->and($cipollino->fresh()->only('slug', 'name'))->toBe(['slug' => 'cipollino-ondulato-ii', 'name' => 'Cipollino Ondulato II']);

    $this->migration->down();

    expect($carrara->fresh()->only('slug', 'name'))->toBe(['slug' => 'carara-white', 'name' => 'Carara White'])
        ->and($cipollino->fresh()->only('slug', 'name'))->toBe(['slug' => 'cippolino-ondualto-ii', 'name' => 'Cippolino Ondualto II']);
});

test('leaves a stone alone when the corrected slug is already taken', function (): void {
    $misspelt = Stone::factory()->create(['slug' => 'carara-white', 'name' => 'Carara White']);
    Stone::factory()->create(['slug' => 'carrara-white', 'name' => 'Carrara White']);

    $this->migration->up();

    expect($misspelt->fresh()->slug)->toBe('carara-white');
});
