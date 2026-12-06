<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A closed inquiry's service coordinator: the after-sales contact who owns
 * the client's concerns once logistics has completed the project.
 *
 * - `inquiries.coordinator_id` is who it is now. Only a closed inquiry
 *   (`process_status = completed`) has one (chk_inquiries_coordinator_closed),
 *   and only a user holding the service_coordinator role can be it
 *   (inquiries_coordinator_guard()). Logistics picks one when closing the
 *   inquiry, or later for an inquiry closed before this; the owner and the
 *   admin may change it.
 * - `inquiry_coordinator_assignments` is every assignment, never changed: who
 *   was made coordinator, who they replaced, by whom and when. The activity
 *   log reads it.
 *
 * Restrict on delete: a coordinator account that holds an inquiry is not
 * deleted from under it (AccountDeletionService counts it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignId('coordinator_id')->nullable()->after('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->index('coordinator_id');
        });

        DB::statement("ALTER TABLE inquiries ADD CONSTRAINT chk_inquiries_coordinator_closed CHECK (coordinator_id IS NULL OR process_status = 'completed')");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION inquiries_coordinator_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.coordinator_id IS NOT NULL
                    AND (TG_OP = 'INSERT' OR NEW.coordinator_id IS DISTINCT FROM OLD.coordinator_id)
                    AND NOT EXISTS (
                        SELECT 1 FROM model_has_roles held JOIN roles role ON role.id = held.role_id
                        WHERE held.model_id = NEW.coordinator_id AND role.name = 'service_coordinator'
                    ) THEN
                    RAISE EXCEPTION 'Only a service coordinator can be an inquiry''s coordinator.' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END
            $$
            SQL);

        DB::statement('CREATE TRIGGER trg_inquiries_coordinator_guard BEFORE INSERT OR UPDATE OF coordinator_id ON inquiries FOR EACH ROW EXECUTE FUNCTION inquiries_coordinator_guard()');

        Schema::create('inquiry_coordinator_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coordinator_id')->constrained('users')->restrictOnDelete();
            // Who they replaced; null for the first.
            $table->foreignId('previous_coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at');

            $table->index(['inquiry_id', 'assigned_at']);
            $table->index('coordinator_id');
        });

        DB::statement('ALTER TABLE inquiry_coordinator_assignments ADD CONSTRAINT chk_inquiry_coordinator_assignments_changed CHECK (previous_coordinator_id IS NULL OR previous_coordinator_id <> coordinator_id)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION inquiry_coordinator_assignments_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'A coordinator assignment is never changed.' USING ERRCODE = 'check_violation';
            END
            $$
            SQL);

        DB::statement('CREATE TRIGGER trg_inquiry_coordinator_assignments_immutable BEFORE UPDATE ON inquiry_coordinator_assignments FOR EACH ROW EXECUTE FUNCTION inquiry_coordinator_assignments_immutable()');
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_coordinator_assignments');
        DB::statement('DROP FUNCTION IF EXISTS inquiry_coordinator_assignments_immutable()');
        DB::statement('DROP TRIGGER IF EXISTS trg_inquiries_coordinator_guard ON inquiries');
        DB::statement('DROP FUNCTION IF EXISTS inquiries_coordinator_guard()');
        DB::statement('ALTER TABLE inquiries DROP CONSTRAINT IF EXISTS chk_inquiries_coordinator_closed');

        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coordinator_id');
        });
    }
};
