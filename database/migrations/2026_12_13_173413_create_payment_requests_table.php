<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An amount accounting asks the client to pay online toward an inquiry
 * ("50% down payment"), posted as a card in the inquiry's thread
 * (PaymentRequestService). Amounts are whole centavos.
 *
 * `open` until the client pays it (`paid`) or it is withdrawn, or overtaken
 * by payments that leave less owed than it asks (`cancelled`, with the
 * reason). Nothing is ever deleted: the card in the thread points here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount_centavos');
            $table->string('label', 60);
            $table->string('note', 255)->nullable();
            $table->string('status', 10)->default('open');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestampsTz();

            $table->index(['inquiry_id', 'status']);
        });

        DB::statement("ALTER TABLE payment_requests ADD CONSTRAINT chk_payment_requests_status CHECK (status IN ('open','paid','cancelled'))");
        DB::statement('ALTER TABLE payment_requests ADD CONSTRAINT chk_payment_requests_amount CHECK (amount_centavos > 0)');
        DB::statement("ALTER TABLE payment_requests ADD CONSTRAINT chk_payment_requests_paid CHECK ((status = 'paid') = (paid_at IS NOT NULL))");
        DB::statement("ALTER TABLE payment_requests ADD CONSTRAINT chk_payment_requests_cancelled CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
