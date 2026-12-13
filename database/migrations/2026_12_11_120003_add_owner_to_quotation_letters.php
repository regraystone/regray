<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The owner a quotation letter names: under BEST REGARDS, and in the contact
 * sentence with their landline, cellular number and email.
 *
 * The name, cellular number and email are copied from the owner's account
 * when the letter is saved, so a later change to the account does not rewrite
 * a letter already sent; the landline is typed on the letter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_letters', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('owner_name', 120)->nullable();
            $table->string('owner_cellular', 30)->nullable();
            $table->string('owner_email', 255)->nullable();
            $table->string('owner_landline', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotation_letters', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn(['owner_name', 'owner_cellular', 'owner_email', 'owner_landline']);
        });
    }
};
