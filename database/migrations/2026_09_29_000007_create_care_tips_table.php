<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('care_tips', function (Blueprint $table) {
            $table->id();
            $table->string('tip', 255)->unique();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_tips');
    }
};
