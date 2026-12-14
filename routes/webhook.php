<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;

Route::post(config('payrex.webhook.path') ?: 'payrex/webhook', WebhookController::class)
    ->middleware([...Arr::wrap(config('payrex.webhook.middleware')), VerifyWebhookSignature::class])
    ->name('payrex.webhook');
