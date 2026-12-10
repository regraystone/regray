<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            // Consent at sign-up: the terms accepted, and marketing emails if opted in (history in user_consents).
            $table->timestampTz('terms_accepted_at')->nullable();
            $table->string('terms_version', 30)->nullable();
            $table->timestampTz('marketing_emails_opted_in_at')->nullable();
            // The account's state, set by the admin on the Accounts page.
            $table->boolean('is_active')->default(true);
            $table->timestampTz('deactivated_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->timestampTz('password_changed_at')->nullable();
            // When the person last used Regray, for "Active 5m ago".
            $table->timestampTz('last_seen_at')->nullable();

            // The Accounts list: the unarchived, by status, newest first.
            $table->index(['archived_at', 'is_active', 'created_at'], 'users_accounts_list_index');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
