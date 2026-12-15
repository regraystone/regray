<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each PayMongo webhook delivery we act on, stored as received (the raw
 * body, as text) before it is processed on the queue
 * (ProcessPaymongoWebhookEvent). PayMongo delivers at least once, so the
 * event id is unique and a repeat is dropped. Pruned after 30 days
 * (PaymongoWebhookEvent::RETENTION_DAYS); the payment itself lives on in
 * `online_payments`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paymongo_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 64)->unique();
            $table->string('type', 60);
            $table->boolean('livemode');
            $table->text('payload');
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->text('error')->nullable();

            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paymongo_webhook_events');
    }
};
