<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The stones a showcase used. (The file keeps its first name, from when
 * showcases were called projects.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showcase_stone', function (Blueprint $table) {
            $table->foreignId('showcase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stone_id')->constrained()->restrictOnDelete();

            $table->primary(['showcase_id', 'stone_id']);
            $table->index('stone_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showcase_stone');
    }
};
