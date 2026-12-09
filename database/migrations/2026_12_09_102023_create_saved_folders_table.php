<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A client's folders for what they save, as Pinterest has boards: each holds
 * any of their saved stones and furniture, and a piece may be in several. A
 * folder holds only pieces its owner has saved: unsaving one takes it out of
 * every folder (SavedFolderService); deleting a folder leaves its pieces saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->timestampsTz();

            $table->index('user_id', 'idx_saved_folders_user_id');
        });

        Schema::create('saved_folder_stones', function (Blueprint $table) {
            $table->foreignId('saved_folder_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stone_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->primary(['saved_folder_id', 'stone_id'], 'pk_saved_folder_stones');
            $table->index('stone_id', 'idx_saved_folder_stones_stone_id');
        });

        Schema::create('saved_folder_furniture', function (Blueprint $table) {
            $table->foreignId('saved_folder_id')->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_id')->constrained('furniture')->cascadeOnDelete();
            $table->timestampTz('created_at');

            $table->primary(['saved_folder_id', 'furniture_id'], 'pk_saved_folder_furniture');
            $table->index('furniture_id', 'idx_saved_folder_furniture_furniture_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_folder_furniture');
        Schema::dropIfExists('saved_folder_stones');
        Schema::dropIfExists('saved_folders');
    }
};
