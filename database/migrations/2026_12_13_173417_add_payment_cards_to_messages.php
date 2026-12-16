<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two more cards an inquiry's thread can show:
 *
 * - `payment_request_card`: a payment request accounting sent
 *   (`payment_request_id`), with its Pay button. It reads the request as it
 *   is now, so it turns to paid or cancelled in place.
 * - `payment_receipt_card`: an online payment PayMongo confirmed
 *   (`online_payment_id`), the receipt.
 *
 * Each is posted once per conversation and request or payment, so a retried
 * listener cannot post it twice. Both carry their inquiry, like the other
 * inquiry cards. The type check is rebuilt with the two added (it is one
 * constraint over every type); rolling back deletes these cards first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('payment_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('online_payment_id')->nullable()->constrained()->restrictOnDelete();
        });

        DB::transaction(function (): void {
            $this->typeCheck(withPaymentCards: true);
            DB::statement("ALTER TABLE messages ADD CONSTRAINT chk_messages_payment_cards CHECK ((type = 'payment_request_card') = (payment_request_id IS NOT NULL) AND (type = 'payment_receipt_card') = (online_payment_id IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX idx_messages_payment_request_card_once ON messages (conversation_id, payment_request_id) WHERE type = 'payment_request_card'");
            DB::statement("CREATE UNIQUE INDEX idx_messages_payment_receipt_card_once ON messages (conversation_id, online_payment_id) WHERE type = 'payment_receipt_card'");
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('messages')->whereIn('type', ['payment_request_card', 'payment_receipt_card'])->delete();
            DB::statement('DROP INDEX IF EXISTS idx_messages_payment_request_card_once');
            DB::statement('DROP INDEX IF EXISTS idx_messages_payment_receipt_card_once');
            DB::statement('ALTER TABLE messages DROP CONSTRAINT chk_messages_payment_cards');
            $this->typeCheck(withPaymentCards: false);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('online_payment_id');
            $table->dropConstrainedForeignId('payment_request_id');
        });
    }

    /** The type check as 2026_09_29_000030_create_messages_table.php made it, with or without the payment cards. */
    private function typeCheck(bool $withPaymentCards): void
    {
        $noSnapshot = 'announced_sales_status IS NULL AND announced_payment_status IS NULL AND announced_process_status IS NULL';
        $noScheduleSnapshot = 'schedule_revision IS NULL AND announced_arrival_at IS NULL AND announced_reason IS NULL';
        $hasCard = 'card_file_name IS NOT NULL AND card_stored_name IS NOT NULL AND card_size_bytes IS NOT NULL AND card_material_count IS NOT NULL AND card_inquiry_name IS NOT NULL AND card_reference IS NOT NULL';
        $noQuotation = 'AND inquiry_file_id IS NULL AND card_file_name IS NULL AND card_stored_name IS NULL AND card_size_bytes IS NULL AND card_revision IS NULL AND card_material_count IS NULL AND card_inquiry_name IS NULL AND card_reference IS NULL';
        $paymentCards = $withPaymentCards ? "
                OR (type IN ('payment_request_card','payment_receipt_card') AND body IS NULL AND inquiry_id IS NOT NULL AND schedule_id IS NULL AND system_event IS NULL AND system_user_id IS NULL
                    AND announced_status IS NULL AND {$noSnapshot} AND {$noScheduleSnapshot} {$noQuotation})" : '';

        DB::statement('ALTER TABLE messages DROP CONSTRAINT chk_messages_type');
        DB::statement("
            ALTER TABLE messages ADD CONSTRAINT chk_messages_type CHECK (
                (type = 'text' AND body IS NOT NULL AND system_event IS NULL AND system_user_id IS NULL AND inquiry_id IS NULL AND schedule_id IS NULL AND announced_status IS NULL
                    AND {$noSnapshot} AND {$noScheduleSnapshot} {$noQuotation})
                OR (type = 'inquiry_card' AND body IS NULL AND inquiry_id IS NOT NULL AND schedule_id IS NULL AND system_event IS NULL AND system_user_id IS NULL
                    AND announced_status IS NOT NULL
                    AND announced_status IN ('pending','cancelled','closed','negotiation','site_visited','on_hold','quoted','revision','won','order_received','measure','sourcing','production','quality_check','ready','dispatched','installation','delayed','for_refund','refunded')
                    AND {$noScheduleSnapshot} {$noQuotation})
                OR (type = 'schedule_card' AND body IS NULL AND schedule_id IS NOT NULL AND announced_status IS NOT NULL AND inquiry_id IS NULL AND system_event IS NULL AND system_user_id IS NULL
                    AND {$noSnapshot}
                    AND announced_status IN ('pending','confirmed','rescheduled','served','cancelled','expired')
                    AND schedule_revision IS NOT NULL AND announced_arrival_at IS NOT NULL {$noQuotation})
                OR (type = 'system' AND body IS NULL AND system_event IS NOT NULL AND inquiry_id IS NULL AND schedule_id IS NULL AND announced_status IS NULL
                    AND {$noSnapshot} AND {$noScheduleSnapshot} {$noQuotation})
                OR (type = 'quotation_card' AND body IS NULL AND inquiry_id IS NOT NULL AND inquiry_file_id IS NOT NULL AND {$hasCard}
                    AND schedule_id IS NULL AND system_event IS NULL AND system_user_id IS NULL AND announced_status IS NULL
                    AND {$noSnapshot} AND {$noScheduleSnapshot}){$paymentCards}
            )
        ");
    }
};
