<?php

use App\Http\Controllers\Webhook\PaymongoWebhookController;
use App\Http\Middleware\VerifyPaymongoSignature;
use Illuminate\Support\Facades\Route;

/*
 * Webhooks, outside the `web` group (bootstrap/app.php): no session, cookies
 * or CSRF token, since the sender is a service, not a browser. Each is let in
 * by its sender's signature over the raw body instead.
 */
Route::post('webhooks/paymongo', [PaymongoWebhookController::class, 'receive'])
    ->middleware(VerifyPaymongoSignature::class)
    ->name('webhooks.paymongo');
