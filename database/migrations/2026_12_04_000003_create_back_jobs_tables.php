<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Back jobs: a client's after-sales concerns on a closed inquiry, owned by its
 * service coordinator (BackJob, BackJobStatusRules).
 *
 * Their own tables, never rows in the inquiry's: the reports read
 * `inquiry_status_history`, `payment_transactions` and `inquiry_files`, and a
 * back job's statuses, payments and files must not count there.
 *
 * - `back_jobs`: the concern, its scope (sales decides: in scope is warranty
 *   work, out of scope is quoted and paid for first), its three tracks (sales
 *   and payment only out of scope, process once logistics has it), who has
 *   it, and how it ended. Only a closed inquiry takes one (the trigger), its
 *   coordinator is a service coordinator and its logistics member logistics.
 * - `back_job_schedules`: logistics' proposed visits; the coordinator approves
 *   or rejects each. One pending and one approved at a time.
 * - `back_job_status_history`: every change, never edited: the back job's own
 *   activity log.
 * - `back_job_files` and `back_job_payments`: as `inquiry_files` and
 *   `payment_transactions`, for the back job's photos, quotation, billing and
 *   receipts.
 *
 * Every column release 2 (quotation and payment) needs is here already.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE IF NOT EXISTS back_job_reference_seq START 1');

        Schema::create('back_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('concern');

            $table->string('scope', 20)->nullable();
            $table->foreignId('scope_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('scope_decided_at')->nullable();
            $table->string('scope_note', 500)->nullable();

            $table->string('sales_status', 20)->nullable();
            $table->timestampTz('sales_status_changed_at')->nullable();
            $table->string('payment_status', 20)->nullable();
            $table->timestampTz('payment_status_changed_at')->nullable();
            $table->string('process_status', 20)->nullable();
            $table->timestampTz('process_status_changed_at')->nullable();

            $table->decimal('quoted_total', 12, 2)->nullable();
            $table->smallInteger('quote_revision')->nullable();
            $table->decimal('contract_total', 12, 2)->nullable();

            $table->foreignId('coordinator_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('handed_off_at')->nullable();
            $table->foreignId('handed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('logistics_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['inquiry_id', 'created_at']);
            $table->index('coordinator_id');
            $table->index('logistics_id');
        });

        foreach ([
            'title' => "btrim(title) <> ''",
            'concern' => "btrim(concern) <> ''",
            'scope' => "scope IS NULL OR scope IN ('in_scope','out_of_scope')",
            'scope_decided' => '(scope IS NULL) = (scope_decided_at IS NULL)',
            'sales_status' => "sales_status IS NULL OR sales_status IN ('quoted','revision','won','rejected')",
            // Quoted only out of scope; in scope is warranty work.
            // IS NOT DISTINCT FROM, not =, so an undecided (NULL) scope fails it
            // rather than passing as unknown; the same below.
            'sales_out_of_scope' => "sales_status IS NULL OR scope IS NOT DISTINCT FROM 'out_of_scope'",
            'payment_status' => "payment_status IS NULL OR payment_status IN ('awaiting','partial','fully_paid')",
            // Billed only once the client approved the quotation.
            'payment_after_won' => "payment_status IS NULL OR sales_status IS NOT DISTINCT FROM 'won'",
            'process_status' => "process_status IS NULL OR process_status IN ('in_progress','on_hold','delayed','completed')",
            // Logistics works it only once it has it.
            'process_after_hand_off' => 'process_status IS NULL OR handed_off_at IS NOT NULL',
            // Handed to logistics in scope, or once paid (partly or in full).
            'hand_off' => "handed_off_at IS NULL OR scope IS NOT DISTINCT FROM 'in_scope' OR COALESCE(payment_status, '') IN ('partial','fully_paid')",
            'logistics_after_hand_off' => 'logistics_id IS NULL OR handed_off_at IS NOT NULL',
            'completed' => "(completed_at IS NOT NULL) = (process_status IS NOT DISTINCT FROM 'completed')",
            'cancelled' => '(cancelled_at IS NULL) = (cancel_reason IS NULL)',
            // Withdrawn only before logistics works it and before any money is in.
            'cancel_before_work' => "cancelled_at IS NULL OR (process_status IS NULL AND (payment_status IS NULL OR payment_status = 'awaiting'))",
            'quoted_total' => 'quoted_total IS NULL OR quoted_total > 0',
            'quote_revision' => 'quote_revision IS NULL OR quote_revision >= 1',
            'contract_total' => 'contract_total IS NULL OR contract_total > 0',
        ] as $name => $check) {
            DB::statement("ALTER TABLE back_jobs ADD CONSTRAINT chk_back_jobs_{$name} CHECK ({$check})");
        }

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION back_jobs_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' AND NOT EXISTS (
                    SELECT 1 FROM inquiries WHERE id = NEW.inquiry_id AND process_status = 'completed'
                ) THEN
                    RAISE EXCEPTION 'A back job is only for a closed inquiry.' USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'UPDATE' AND NEW.inquiry_id IS DISTINCT FROM OLD.inquiry_id THEN
                    RAISE EXCEPTION 'A back job is never moved to another inquiry.' USING ERRCODE = 'check_violation';
                END IF;

                IF (TG_OP = 'INSERT' OR NEW.coordinator_id IS DISTINCT FROM OLD.coordinator_id) AND NOT EXISTS (
                    SELECT 1 FROM model_has_roles held JOIN roles role ON role.id = held.role_id
                    WHERE held.model_id = NEW.coordinator_id AND role.name = 'service_coordinator'
                ) THEN
                    RAISE EXCEPTION 'Only a service coordinator can own a back job.' USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.logistics_id IS NOT NULL AND (TG_OP = 'INSERT' OR NEW.logistics_id IS DISTINCT FROM OLD.logistics_id) AND NOT EXISTS (
                    SELECT 1 FROM model_has_roles held JOIN roles role ON role.id = held.role_id
                    WHERE held.model_id = NEW.logistics_id AND role.name = 'logistics'
                ) THEN
                    RAISE EXCEPTION 'Only someone from logistics can take a back job.' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END
            $$
            SQL);

        DB::statement('CREATE TRIGGER trg_back_jobs_guard BEFORE INSERT OR UPDATE ON back_jobs FOR EACH ROW EXECUTE FUNCTION back_jobs_guard()');

        Schema::create('back_job_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('back_job_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->string('status', 20);
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('proposed_at');
            $table->string('proposal_note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();

            $table->index(['back_job_id', 'proposed_at']);
            $table->index(['status', 'starts_at']);
        });

        DB::statement("ALTER TABLE back_job_schedules ADD CONSTRAINT chk_back_job_schedules_status CHECK (status IN ('proposed','approved','rejected','superseded'))");
        DB::statement('ALTER TABLE back_job_schedules ADD CONSTRAINT chk_back_job_schedules_ends CHECK (ends_at IS NULL OR ends_at > starts_at)');
        // Decided once the coordinator approves or rejects it; a superseded one was approved first.
        DB::statement("ALTER TABLE back_job_schedules ADD CONSTRAINT chk_back_job_schedules_decided CHECK ((status = 'proposed') = (decided_at IS NULL))");
        DB::statement("ALTER TABLE back_job_schedules ADD CONSTRAINT chk_back_job_schedules_rejected_note CHECK (status <> 'rejected' OR btrim(coalesce(decision_note, '')) <> '')");
        DB::statement("CREATE UNIQUE INDEX back_job_schedules_one_proposed ON back_job_schedules (back_job_id) WHERE status = 'proposed'");
        DB::statement("CREATE UNIQUE INDEX back_job_schedules_one_approved ON back_job_schedules (back_job_id) WHERE status = 'approved'");

        Schema::create('back_job_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('back_job_id')->constrained()->cascadeOnDelete();
            $table->string('track', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            // Who it was about: the coordinator a back job was given to, the logistics member who took it.
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('back_job_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestampTz('changed_at');

            $table->index(['back_job_id', 'changed_at']);
        });

        DB::statement("ALTER TABLE back_job_status_history ADD CONSTRAINT chk_back_job_status_history_track CHECK (track IN ('logged','edited','scope','sales','payment','process','assignment','schedule','cancelled'))");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION back_job_status_history_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                -- Only a person or schedule it names may go (ON DELETE SET NULL); nothing else changes.
                IF (NEW.id, NEW.back_job_id, NEW.track, NEW.from_status, NEW.to_status, NEW.note, NEW.changed_at)
                        IS NOT DISTINCT FROM (OLD.id, OLD.back_job_id, OLD.track, OLD.from_status, OLD.to_status, OLD.note, OLD.changed_at)
                    AND (NEW.changed_by IS NULL OR NEW.changed_by = OLD.changed_by)
                    AND (NEW.subject_user_id IS NULL OR NEW.subject_user_id = OLD.subject_user_id)
                    AND (NEW.back_job_schedule_id IS NULL OR NEW.back_job_schedule_id = OLD.back_job_schedule_id) THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'A back job''s history is never changed.' USING ERRCODE = 'check_violation';
            END
            $$
            SQL);

        DB::statement('CREATE TRIGGER trg_back_job_status_history_immutable BEFORE UPDATE ON back_job_status_history FOR EACH ROW EXECUTE FUNCTION back_job_status_history_immutable()');

        Schema::create('back_job_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('back_job_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 30);
            $table->foreignId('status_history_id')->nullable()->constrained('back_job_status_history')->restrictOnDelete();
            $table->smallInteger('revision')->nullable();
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('stored_name', 100);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->softDeletesTz();

            $table->index(['back_job_id', 'document_type']);
            $table->index('status_history_id');
            $table->unique(['back_job_id', 'stored_name']);
        });

        DB::statement("ALTER TABLE back_job_files ADD CONSTRAINT chk_back_job_files_document_type CHECK (document_type IN ('concern_photo','quotation','billing_statement','receipt','invoice'))");
        DB::statement('ALTER TABLE back_job_files ADD CONSTRAINT chk_back_job_files_revision CHECK (revision IS NULL OR revision >= 1)');

        Schema::create('back_job_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('back_job_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('received_at');
            $table->timestampTz('created_at');

            $table->index(['back_job_id', 'received_at']);
        });

        DB::statement('ALTER TABLE back_job_payments ADD CONSTRAINT chk_back_job_payments_amount CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('back_job_payments');
        Schema::dropIfExists('back_job_files');
        Schema::dropIfExists('back_job_status_history');
        DB::statement('DROP FUNCTION IF EXISTS back_job_status_history_immutable()');
        Schema::dropIfExists('back_job_schedules');
        Schema::dropIfExists('back_jobs');
        DB::statement('DROP FUNCTION IF EXISTS back_jobs_guard()');
        DB::statement('DROP SEQUENCE IF EXISTS back_job_reference_seq');
    }
};
