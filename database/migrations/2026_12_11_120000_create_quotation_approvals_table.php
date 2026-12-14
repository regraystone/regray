<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A quotation sales has submitted, waiting for the owner's approval before it
 * reaches the client (QuotationApprovalService): an inquiry's, or an
 * out-of-scope back job's, never both.
 *
 * The quote move itself (quoted or revision, with its total and note) is held
 * here and only made once the owner approves, so the inquiry's status, its
 * thread cards and the client's notifications all wait for that. The PDF is
 * already on the private disk; approving records it as the inquiry's (or the
 * back job's) file at the same path, linked from `inquiry_file_id` /
 * `back_job_file_id`. A rejected or withdrawn one keeps its file, as the
 * record of what was turned down.
 *
 * Sales names the owner who approves it (`approver_id`), who alone is asked
 * and may decide, besides the admin; with no owner in the studio there is
 * none, and the admin decides.
 *
 * One pending at a time per inquiry and per back job (the partial unique
 * indexes); decided once approved, rejected (with the reason) or withdrawn
 * (by sales, or by itself when the inquiry or back job is cancelled or the
 * client declines).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('back_job_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('to_status', 20);
            $table->decimal('quoted_total', 12, 2);
            $table->string('note', 500);
            $table->string('status', 20);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('stored_name', 100);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64)->nullable();
            $table->foreignId('inquiry_file_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('back_job_file_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();

            $table->index(['inquiry_id', 'requested_at']);
            $table->index(['back_job_id', 'requested_at']);
            $table->index('status');
            $table->index(['approver_id', 'status']);
        });

        DB::statement('ALTER TABLE quotation_approvals ADD CONSTRAINT chk_quotation_approvals_subject CHECK ((inquiry_id IS NULL) <> (back_job_id IS NULL))');
        DB::statement("ALTER TABLE quotation_approvals ADD CONSTRAINT chk_quotation_approvals_to_status CHECK (to_status IN ('quoted','revision'))");
        DB::statement('ALTER TABLE quotation_approvals ADD CONSTRAINT chk_quotation_approvals_total CHECK (quoted_total > 0)');
        DB::statement("ALTER TABLE quotation_approvals ADD CONSTRAINT chk_quotation_approvals_status CHECK (status IN ('pending','approved','rejected','withdrawn'))");
        DB::statement("ALTER TABLE quotation_approvals ADD CONSTRAINT chk_quotation_approvals_decided CHECK ((status = 'pending') = (decided_at IS NULL))");
        DB::statement("ALTER TABLE quotation_approvals ADD CONSTRAINT chk_quotation_approvals_rejected_note CHECK (status <> 'rejected' OR btrim(coalesce(decision_note, '')) <> '')");
        DB::statement("CREATE UNIQUE INDEX quotation_approvals_one_pending_inquiry ON quotation_approvals (inquiry_id) WHERE status = 'pending' AND inquiry_id IS NOT NULL");
        DB::statement("CREATE UNIQUE INDEX quotation_approvals_one_pending_back_job ON quotation_approvals (back_job_id) WHERE status = 'pending' AND back_job_id IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_approvals');
    }
};
