<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client's showroom visit reminders (`schedules:remind-clients`), each
 * stamped with the `arrival_at` it was sent for: sent once for that time, and
 * due again once the visit moves.
 *
 * - `client_day_reminded_for`: the midnight reminder on the visit's day.
 * - `client_hour_reminded_for`: the reminder an hour before it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            $table->timestampTz('client_day_reminded_for')->nullable()->after('marketing_reminded_at');
            $table->timestampTz('client_hour_reminded_for')->nullable()->after('client_day_reminded_for');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            $table->dropColumn(['client_day_reminded_for', 'client_hour_reminded_for']);
        });
    }
};
