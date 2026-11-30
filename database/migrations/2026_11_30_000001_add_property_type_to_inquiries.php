<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the project is residential or commercial (`PropertyType`), asked of
 * every service on the Inquire page and required there. Null on an inquiry
 * sent before it was asked; a CHECK holds it to the two answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('property_type', 20)->nullable();
        });

        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT chk_inquiries_property_type CHECK (property_type IN ('residential','commercial'))");
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropColumn('property_type');
        });
    }
};
