<?php

namespace App\Console\Commands;

use App\Enums\OnlinePaymentStatus;
use App\Models\OnlinePayment;
use App\Services\Payments\OnlinePaymentService;
use App\Services\Payments\PaymongoException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

/**
 * The sweep behind the webhook: every checkout still pending a few minutes
 * after it was made is looked up at PayMongo (OnlinePaymentService::sync()),
 * so a payment whose webhook never arrived is still recorded, and one past
 * its time unpaid is expired, here and at PayMongo. A checkout PayMongo never
 * made (the call to make it did not come back) is marked failed.
 */
class SyncOnlinePaymentsCommand extends Command
{
    /** A checkout this young is left to the webhook and the return page. */
    public const GRACE_MINUTES = 5;

    protected $signature = 'payments:sync';

    protected $description = 'Record online payments PayMongo confirmed without a webhook, and expire checkouts past their time.';

    public function __construct(
        public readonly OnlinePaymentService $payments,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $before = Date::now()->subMinutes(self::GRACE_MINUTES);
        $settled = 0;

        OnlinePayment::query()
            ->where('status', OnlinePaymentStatus::Pending->value)
            ->whereNull('checkout_session_id')
            ->where('created_at', '<', $before)
            ->update(['status' => OnlinePaymentStatus::Failed->value, 'failure_reason' => 'The checkout was never made.', 'updated_at' => Date::now()->setTimezone(config('app.timezone'))]);

        $pending = OnlinePayment::query()
            ->where('status', OnlinePaymentStatus::Pending->value)
            ->whereNotNull('checkout_session_id')
            ->where('created_at', '<', $before)
            ->orderBy('id')
            ->get();

        foreach ($pending as $payment) {
            try {
                if (! $this->payments->expireIfStale($payment)->isPending()) {
                    $settled++;
                }
            } catch (PaymongoException $exception) {
                report($exception);
            }
        }

        $this->info("Settled {$settled} of {$pending->count()} pending online payments.");

        return self::SUCCESS;
    }
}
