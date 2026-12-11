<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Appointments: a client's showroom visit, the installation or the delivery
 * of one of their accepted orders, and an inquiry's own target date.
 *
 * - `kind`: `showroom_visit`, `installation` or `delivery` (ScheduleKind);
 *   null for an inquiry's target date, which is not a booking. `order_id`:
 *   the accepted inquiry an installation or a delivery is for (not
 *   `inquiry_id`, which stays the inquiry's one target date). An order has at
 *   most one open installation and one open delivery at a time.
 * - A booking outside an inquiry is confirmed by the sales member marketing
 *   assigns it to: `awaiting_sales` is assigned, not yet confirmed (a client
 *   reads it as `pending`). `assigned_to` is that sales member, `assigned_by`
 *   who assigned it, `assigned_at` when. A decline clears `assigned_to` and
 *   `assigned_at` and keeps `assigned_by`, so whoever assigned it can assign
 *   it again; `declined_*` is the last decline, kept until then.
 * - `sales_reminded_at` and `marketing_reminded_at`: when its sales member
 *   was last reminded to answer, and marketing that it still has none
 *   (`schedules:remind`). `client_day_reminded_for` and
 *   `client_hour_reminded_for`: the `arrival_at` the client's day-of and
 *   hour-before reminders were sent for (`schedules:remind-clients`), so each
 *   is sent once for that time and due again once the visit moves.
 * - `client_record_id`: the client record it is for, a walk-in client with no
 *   account included (`client_id` stays null). A booking outside an inquiry
 *   is always for an account or a record (`chk_schedules_client`).
 *
 * No CHECK ties `awaiting_sales` to `assigned_to`: the foreign keys null on
 * delete, and a deleted sales account must not block the delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            // NULL for a direct (walk-in) client's inquiry visit: they have no account.
            $table->foreignId('client_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('booked_by_type', 10);
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->timestampTz('arrival_at');
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            // Why it was last adjusted; every earlier reason is in the audit log.
            $table->string('change_reason', 255)->nullable();
            // Counts its changes, so each one can post its own card (messages.schedule_revision).
            $table->unsignedInteger('revision')->default(0);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at')->nullable();
            $table->foreignId('declined_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('declined_at')->nullable();
            $table->string('decline_reason', 255)->nullable();
            $table->timestampTz('sales_reminded_at')->nullable();
            $table->timestampTz('marketing_reminded_at')->nullable();
            $table->foreignId('client_record_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->string('kind', 20)->nullable();
            $table->foreignId('order_id')->nullable()->constrained('inquiries')->nullOnDelete();
            $table->timestampTz('client_day_reminded_for')->nullable();
            $table->timestampTz('client_hour_reminded_for')->nullable();

            $table->index(['client_id', 'arrival_at']);
            $table->index(['status', 'arrival_at']);
            $table->index('assigned_to');
            $table->index('assigned_by');
            $table->index('client_record_id');
        });

        // One inquiry has one deadline visit. A booking has no inquiry.
        DB::statement('CREATE UNIQUE INDEX idx_schedules_inquiry_once ON schedules (inquiry_id) WHERE inquiry_id IS NOT NULL');
        DB::statement("CREATE UNIQUE INDEX idx_schedules_order_open ON schedules (order_id, kind) WHERE order_id IS NOT NULL AND status IN ('pending','awaiting_sales','confirmed')");

        DB::statement("ALTER TABLE schedules ADD CONSTRAINT chk_schedules_status CHECK (status IN ('pending','awaiting_sales','confirmed','served','cancelled','expired'))");
        DB::statement("ALTER TABLE schedules ADD CONSTRAINT chk_schedules_booked_by_type CHECK (booked_by_type IN ('client','staff'))");
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT chk_schedules_approved CHECK (approved_by IS NULL OR approved_at IS NOT NULL)');
        // A cancellation always says when and why. Whether a confirmed visit names
        // its approver is ScheduleService's to keep: approved_by is cleared when
        // that user is deleted, and an inquiry's visit is confirmed with none.
        DB::statement("ALTER TABLE schedules ADD CONSTRAINT chk_schedules_cancelled CHECK (status <> 'cancelled' OR (cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL))");
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT chk_schedules_declined CHECK ((declined_at IS NULL) = (decline_reason IS NULL))');
        DB::statement('ALTER TABLE schedules ADD CONSTRAINT chk_schedules_client CHECK (inquiry_id IS NOT NULL OR client_id IS NOT NULL OR client_record_id IS NOT NULL)');
        DB::statement("ALTER TABLE schedules ADD CONSTRAINT chk_schedules_kind CHECK (kind IS NULL OR kind IN ('showroom_visit','installation','delivery'))");
        DB::statement("ALTER TABLE schedules ADD CONSTRAINT chk_schedules_order_kind CHECK (order_id IS NULL OR kind IN ('installation','delivery'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
