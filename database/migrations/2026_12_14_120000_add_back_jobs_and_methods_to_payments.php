<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments for an out-of-scope back job too, and how every payment
 * was made.
 *
 * - `payment_requests.back_job_id` and `online_payments.back_job_id`: set
 *   when the request or checkout is for one of the inquiry's back jobs. The
 *   inquiry is kept on both either way, since the cards go to its thread.
 * - `online_payments.back_job_payment_id`: a back job's payment, once paid,
 *   is recorded in `back_job_payments` instead of `payment_transactions`, so
 *   the inquiry's figures and the sales reports never count it.
 * - `method` on `payment_transactions` and `back_job_payments`: cash, bank
 *   transfer or check for a payment accounting records, `online` for one
 *   PayMongo confirmed. Null on the rows from before, and on refunds.
 * - `back_job_payments.reference`: PayMongo's payment id, for an online one.
 *
 * The checks and the one-open-checkout index are rebuilt to tell the two
 * apart. Rolling back deletes the back jobs' requests and checkouts first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->foreignId('back_job_id')->nullable()->after('inquiry_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->foreignId('back_job_id')->nullable()->after('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('back_job_payment_id')->nullable()->unique()->after('payment_transaction_id')->constrained()->restrictOnDelete();
        });

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->string('method', 20)->nullable()->after('amount');
        });

        Schema::table('back_job_payments', function (Blueprint $table) {
            $table->string('method', 20)->nullable()->after('amount');
            $table->string('reference', 60)->nullable()->unique()->after('method');
        });

        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT chk_payment_transactions_method CHECK (method IN ('cash','bank_transfer','check','online'))");
        DB::statement("ALTER TABLE back_job_payments ADD CONSTRAINT chk_back_job_payments_method CHECK (method IN ('cash','bank_transfer','check','online'))");

        // Paid: in the inquiry's ledger, or (a back job's) in its own, never both.
        DB::statement('ALTER TABLE online_payments DROP CONSTRAINT chk_online_payments_paid');
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_paid CHECK (status <> 'paid' OR (payment_id IS NOT NULL AND paid_at IS NOT NULL AND receipt_number IS NOT NULL AND ((back_job_id IS NULL AND payment_transaction_id IS NOT NULL) OR (back_job_id IS NOT NULL AND back_job_payment_id IS NOT NULL))))");
        DB::statement('ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_ledger CHECK ((back_job_id IS NULL OR payment_transaction_id IS NULL) AND (back_job_id IS NOT NULL OR back_job_payment_id IS NULL))');

        // One open checkout per inquiry or back job, and request (the balance counting as one).
        DB::statement('DROP INDEX idx_online_payments_one_pending');
        DB::statement("CREATE UNIQUE INDEX idx_online_payments_one_pending ON online_payments (inquiry_id, (COALESCE(back_job_id, 0)), (COALESCE(payment_request_id, 0))) WHERE status = 'pending'");
    }

    public function down(): void
    {
        DB::statement('DELETE FROM messages WHERE online_payment_id IN (SELECT id FROM online_payments WHERE back_job_id IS NOT NULL) OR payment_request_id IN (SELECT id FROM payment_requests WHERE back_job_id IS NOT NULL)');
        DB::statement('DELETE FROM online_payments WHERE back_job_id IS NOT NULL');
        DB::statement('DELETE FROM payment_requests WHERE back_job_id IS NOT NULL');

        DB::statement('DROP INDEX idx_online_payments_one_pending');
        DB::statement("CREATE UNIQUE INDEX idx_online_payments_one_pending ON online_payments (inquiry_id, (COALESCE(payment_request_id, 0))) WHERE status = 'pending'");
        DB::statement('ALTER TABLE online_payments DROP CONSTRAINT chk_online_payments_ledger');
        DB::statement('ALTER TABLE online_payments DROP CONSTRAINT chk_online_payments_paid');
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_paid CHECK (status <> 'paid' OR (payment_id IS NOT NULL AND paid_at IS NOT NULL AND payment_transaction_id IS NOT NULL AND receipt_number IS NOT NULL))");

        DB::statement('ALTER TABLE back_job_payments DROP CONSTRAINT chk_back_job_payments_method');
        DB::statement('ALTER TABLE payment_transactions DROP CONSTRAINT chk_payment_transactions_method');

        Schema::table('back_job_payments', function (Blueprint $table) {
            $table->dropUnique(['reference']);
            $table->dropColumn(['method', 'reference']);
        });

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropColumn('method');
        });

        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('back_job_payment_id');
            $table->dropConstrainedForeignId('back_job_id');
        });

        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('back_job_id');
        });
    }
};
