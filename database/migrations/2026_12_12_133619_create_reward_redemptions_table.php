<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regray Rewards: a client's requests to redeem points, and the bell's
 * `reward` notifications about them.
 *
 * Points earned are not stored: they are read off the client's fully paid
 * inquiries (RewardsService), so a refund takes them back. Only what is spent
 * is written here.
 *
 * - `client_id` is the member (`clients`), so a walk-in's points are theirs.
 * - `reward` is what it is redeemed for (RewardKind); `points` how many.
 * - `status` is pending (its points held), approved (spent) or declined
 *   (given back, with `decline_reason`), decided by `decided_by`.
 * - A `reward` notification's `target_id` is a redemption.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reward', 30);
            $table->unsignedInteger('points');
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('decline_reason', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->index(['client_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE reward_redemptions ADD CONSTRAINT chk_reward_redemptions_reward CHECK (reward IN ('product_credit','product_discount','delivery_credit','installation_credit','furniture_accessories'))");
        DB::statement("ALTER TABLE reward_redemptions ADD CONSTRAINT chk_reward_redemptions_status CHECK (status IN ('pending','approved','declined'))");
        DB::statement('ALTER TABLE reward_redemptions ADD CONSTRAINT chk_reward_redemptions_points CHECK (points > 0)');
        DB::statement("ALTER TABLE reward_redemptions ADD CONSTRAINT chk_reward_redemptions_decided CHECK ((status = 'pending') = (decided_at IS NULL))");

        DB::transaction(function () {
            DB::statement('ALTER TABLE notifications DROP CONSTRAINT chk_notifications_type');
            DB::statement("ALTER TABLE notifications ADD CONSTRAINT chk_notifications_type CHECK (type IN ('message','inquiry','schedule','reward'))");
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DB::table('notifications')->where('type', 'reward')->delete();
            DB::statement('ALTER TABLE notifications DROP CONSTRAINT chk_notifications_type');
            DB::statement("ALTER TABLE notifications ADD CONSTRAINT chk_notifications_type CHECK (type IN ('message','inquiry','schedule'))");
        });

        Schema::dropIfExists('reward_redemptions');
    }
};
