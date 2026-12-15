<?php

namespace App\Console\Commands;

use App\Http\Controllers\Webhook\PaymongoWebhookController;
use App\Services\Payments\PaymongoClient;
use App\Services\Payments\PaymongoException;
use Illuminate\Console\Command;

/**
 * Registers Regray's webhook with PayMongo, for the mode of the keys
 * configured (test keys make a test webhook, live keys a live one), and
 * shows its signing secret once, to put in PAYMONGO_WEBHOOK_SECRET. PayMongo
 * does not show the secret again.
 */
class CreatePaymongoWebhookCommand extends Command
{
    protected $signature = 'paymongo:webhook {url? : The webhook URL; defaults to this app\'s own}';

    protected $description = 'Register the PayMongo webhook and show its signing secret once.';

    public function handle(PaymongoClient $paymongo): int
    {
        $given = $this->argument('url');
        $url = is_string($given) && $given !== '' ? $given : route('webhooks.paymongo');

        if (! str_starts_with($url, 'https://')) {
            $this->error("PayMongo only delivers to https: {$url}");

            return self::FAILURE;
        }

        try {
            $webhook = $paymongo->createWebhook($url, PaymongoWebhookController::EVENTS);
        } catch (PaymongoException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(($paymongo->isLive() ? 'Live' : 'Test')." webhook {$webhook['id']} delivers to {$url}.");
        $this->line('Put this in PAYMONGO_WEBHOOK_SECRET now; PayMongo will not show it again:');
        $this->line((string) data_get($webhook, 'attributes.secret_key'));

        return self::SUCCESS;
    }
}
