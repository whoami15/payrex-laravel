<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexServiceProvider;

$webhookPath = PayrexServiceProvider::normalizeWebhookPath(config('payrex.webhook.path', 'payrex/webhook'));
$middleware = PayrexServiceProvider::normalizeWebhookMiddleware(config('payrex.webhook.middleware', []));

Route::post($webhookPath, WebhookController::class)
    ->middleware([...$middleware, VerifyWebhookSignature::class])
    ->name('payrex.webhook');
