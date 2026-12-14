<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One attempt by a client to pay online through PayMongo's hosted checkout:
 * toward a payment request, or toward the balance (no request). Amounts are
 * whole centavos: `amount` counts toward the contract, `fee` is the
 * convenience fee on top, and `total` is what PayMongo charges.
 *
 * - `pending` from the moment the checkout is made until PayMongo says it was
 *   paid (`paid`), or it runs out unpaid (`expired`), or it could not be made
 *   (`failed`). A payment PayMongo confirms is recorded whatever this row
 *   said, so money received is never lost.
 * - A paid row has its PayMongo payment, its ledger row
 *   (`payment_transaction_id`) and its acknowledgement receipt number
 *   (`AR-000001`, from `payment_receipt_seq`).
 * - One pending checkout per inquiry and request at a time (the balance
 *   counting as one request): starting another expires the earlier one.
 * - Card details never reach Regray: only the brand and last four digits
 *   PayMongo reports back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 10);
            $table->unsignedBigInteger('amount_centavos');
            $table->unsignedBigInteger('fee_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->uuid('idempotency_key')->unique();
            $table->string('checkout_session_id', 64)->nullable()->unique();
            $table->string('payment_intent_id', 64)->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->string('payment_id', 64)->nullable()->unique();
            $table->string('status', 10)->default('pending');
            $table->string('card_brand', 20)->nullable();
            $table->string('card_last4', 4)->nullable();
            $table->unsignedBigInteger('paymongo_fee_centavos')->nullable();
            $table->unsignedBigInteger('net_centavos')->nullable();
            $table->foreignId('payment_transaction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('receipt_number', 20)->nullable()->unique();
            $table->string('failure_reason', 255)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();

            $table->index(['inquiry_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_method CHECK (method IN ('card','gcash','paymaya','qrph'))");
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_status CHECK (status IN ('pending','paid','failed','expired'))");
        DB::statement('ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_amounts CHECK (amount_centavos > 0 AND total_centavos = amount_centavos + fee_centavos)');
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT chk_online_payments_paid CHECK (status <> 'paid' OR (payment_id IS NOT NULL AND paid_at IS NOT NULL AND payment_transaction_id IS NOT NULL AND receipt_number IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX idx_online_payments_one_pending ON online_payments (inquiry_id, (COALESCE(payment_request_id, 0))) WHERE status = 'pending'");
        DB::statement('CREATE SEQUENCE IF NOT EXISTS payment_receipt_seq START 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
        DB::statement('DROP SEQUENCE IF EXISTS payment_receipt_seq');
    }
};
