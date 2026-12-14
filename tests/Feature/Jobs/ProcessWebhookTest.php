<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\WebhookFailed;
use LegionHQ\LaravelPayrex\Events\WebhookProcessed;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

it('provides Horizon tags, displayName, and default retry backoff', function () {
    $job = new ProcessWebhook(WebhookPayload::make('payment_intent.succeeded'));

    expect($job->tries)->toBe(10)
        ->and($job->maxExceptions)->toBe(3)
        ->and($job->timeout)->toBe(60)
        ->and($job->backoff)->toBe([10, 60])
        ->and($job->displayName())->toBe('payrex:webhook:payment_intent.succeeded')
        ->and($job->tags())->toContain('payrex', 'payrex:webhook', 'payrex:event:payment_intent.succeeded')
        ->and(collect($job->tags())->first(fn (string $tag): bool => str_starts_with($tag, 'payrex:id:evt_test_')))->not->toBeNull();
});

it('skips already-handled events without acquiring the execution lock or dispatching listeners', function () {
    Event::fake([WebhookReceived::class, PaymentIntentSucceeded::class, WebhookProcessed::class, WebhookFailed::class]);

    $payload = WebhookPayload::make('payment_intent.succeeded', ['id' => 'pi_handled_1']);
    $key = "payrex:webhook:{$payload['id']}";
    Cache::put($key, WebhookController::HANDLED, 3600);

    $heldLock = Cache::lock("{$key}:lock", 60);
    expect($heldLock->get())->toBeTrue();

    $job = new ProcessWebhook($payload, deduplicationKey: $key);
    $job->handle(app(CacheFactory::class));

    Event::assertNotDispatched(WebhookReceived::class);
    Event::assertNotDispatched(PaymentIntentSucceeded::class);
    Event::assertNotDispatched(WebhookProcessed::class);

    // A duplicate failing after another worker marked HANDLED must leave HANDLED and active locks intact
    $job->failed(new RuntimeException('MaxAttemptsExceededException'));

    expect(Cache::get($key))->toBe(WebhookController::HANDLED)
        ->and(Cache::lock("{$key}:lock", 60)->get())->toBeFalse();
    Event::assertNotDispatched(WebhookFailed::class);

    $heldLock->release();
});

it('prevents concurrent execution via an atomic execution lock and releases contended jobs', function () {
    Event::fake([PaymentIntentSucceeded::class, WebhookReceived::class, WebhookProcessed::class, WebhookFailed::class]);

    $payload = WebhookPayload::make('payment_intent.succeeded', ['id' => 'pi_lock_1']);
    $dedupKey = 'payrex:webhook:evt_concurrent_1';

    $heldLock = Cache::lock("{$dedupKey}:lock", 60);
    expect($heldLock->get())->toBeTrue();

    $releasedWith = null;
    $queueJob = Mockery::mock(QueueJob::class);
    $queueJob->shouldReceive('release')
        ->once()
        ->with(20)
        ->andReturnUsing(function (int $delay) use (&$releasedWith): void {
            $releasedWith = $delay;
        });

    $job = new ProcessWebhook($payload, $dedupKey);
    $job->setJob($queueJob);
    $job->handle(app('cache'));

    expect($releasedWith)->toBe(20);
    Event::assertNotDispatched(PaymentIntentSucceeded::class);
    Event::assertNotDispatched(WebhookProcessed::class);
    Event::assertNotDispatched(WebhookFailed::class);

    $heldLock->release();

    // Once lock is free, processing succeeds normally and marks handled
    $job->handle(app('cache'));

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 1);
    Event::assertDispatchedTimes(WebhookProcessed::class, 1);
    expect(Cache::get($dedupKey))->toBe(WebhookController::HANDLED);
});

it('protects active worker processing markers via owner tokens while allowing timed-out owners to clean up', function () {
    Event::fake([WebhookFailed::class]);

    $payload = WebhookPayload::make('payment_intent.succeeded', ['id' => 'pi_contended_fail']);
    $dedupKey = 'payrex:webhook:evt_contended_fail';
    Cache::put($dedupKey, WebhookController::processingMarker('token_owner_a'), 300);

    // Worker A holds the execution lock while a foreign duplicate (token_owner_b) permanently fails
    $activeLock = Cache::lock("{$dedupKey}:lock", 60);
    expect($activeLock->get())->toBeTrue();

    $queueJob = Mockery::mock(QueueJob::class);
    $queueJob->shouldReceive('attempts')->andReturn(10);

    $foreignDuplicate = unserialize(serialize(new ProcessWebhook($payload, $dedupKey, processingToken: 'token_owner_b')));
    $foreignDuplicate->setJob($queueJob);
    $foreignDuplicate->failed(new RuntimeException('MaxAttemptsExceededException'));

    expect(Cache::get($dedupKey))->toBe('processing:token_owner_a')
        ->and(Cache::lock("{$dedupKey}:lock", 60)->get())->toBeFalse();
    Event::assertNotDispatched(WebhookFailed::class);

    // Owner A itself times out (SIGALRM while lock is still held!): must clear its own marker, force-release lock, and emit WebhookFailed
    $ownerTimeout = unserialize(serialize(new ProcessWebhook($payload, $dedupKey, processingToken: 'token_owner_a')));
    $ownerTimeout->setJob($queueJob);
    $ownerTimeout->failed(new TimeoutExceededException('Process exceeded timeout'));

    expect(Cache::has($dedupKey))->toBeFalse()
        ->and(Cache::lock("{$dedupKey}:lock", 60)->get())->toBeTrue();
    Event::assertDispatchedTimes(WebhookFailed::class, 1);
    Event::assertDispatched(WebhookFailed::class, fn (WebhookFailed $event): bool => $event->attempt === 10
        && $event->exception->getMessage() === 'Process exceeded timeout');

    Cache::lock("{$dedupKey}:lock", 60)->forceRelease();
});

it('extends processing TTL across retry backoff and emits WebhookFailed exactly once via CallQueuedHandler::failed() across serialization', function () {
    $failedEvents = [];

    Event::listen(WebhookFailed::class, function (WebhookFailed $event) use (&$failedEvents): void {
        $failedEvents[] = [
            'attempt' => $event->attempt,
            'message' => $event->exception->getMessage(),
        ];
    });

    Event::listen(PaymentIntentSucceeded::class, function (): never {
        throw new RuntimeException('Temporary downstream outage');
    });

    $payload = [
        'id' => 'evt_retry_ttl',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_retry_1', 'resource' => 'payment_intent'],
    ];
    $dedupKey = 'payrex:webhook:evt_retry_ttl';
    Cache::put($dedupKey, WebhookController::PROCESSING, 30);

    $serializedCommand = serialize(new ProcessWebhook($payload, $dedupKey, processingTtl: 30));

    // Attempt 1 (even after prior lock releases bumped attempts to 3): TTL extended, zero premature WebhookFailed
    $attemptOneJob = Mockery::mock(QueueJob::class);
    $attemptOneJob->shouldReceive('attempts')->andReturn(1);

    $job1 = unserialize($serializedCommand);
    $job1->setJob($attemptOneJob);

    expect(fn () => $job1->handle(app('cache')))->toThrow(RuntimeException::class, 'Temporary downstream outage');
    expect($failedEvents)->toBe([]);

    // 35s later (past initial 30s TTL, still inside 40s extended TTL): HTTP redelivery gets 409
    $this->travel(35)->seconds();

    $json = json_encode($payload, JSON_THROW_ON_ERROR);
    $this->call('POST', route('payrex.webhook'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($json, config('payrex.webhook.secret')),
    ], content: $json)->assertStatus(409);

    // Final exception attempt followed by Laravel's real CallQueuedHandler::failed() (which unserializes a fresh job!)
    $finalQueueJob = Mockery::mock(QueueJob::class);
    $finalQueueJob->shouldReceive('attempts')->andReturn(3);
    $finalQueueJob->shouldReceive('payload')->andReturn([]);
    $finalQueueJob->shouldReceive('uuid')->andReturn('uuid-123');

    $job3 = unserialize($serializedCommand);
    $job3->setJob($finalQueueJob);

    expect(fn () => $job3->handle(app('cache')))->toThrow(RuntimeException::class, 'Temporary downstream outage');
    expect($failedEvents)->toBe([]);

    app(CallQueuedHandler::class)->failed(
        ['command' => $serializedCommand],
        new RuntimeException('Temporary downstream outage'),
        'uuid-123',
        $finalQueueJob,
    );

    expect($failedEvents)->toBe([
        ['attempt' => 3, 'message' => 'Temporary downstream outage'],
    ])->and(Cache::has($dedupKey))->toBeFalse();
});

it('handles SyncJob lock contention, DateTimeInterface backoff, rescue-wrapped WebhookFailed listeners, and blank tags', function () {
    $payload = [
        'id' => '   ',
        'type' => '   ',
        'livemode' => false,
        'data' => ['id' => 'pi_sync_1', 'resource' => 'payment_intent'],
    ];
    $dedupKey = 'payrex:webhook:evt_sync_lock';

    // Blank id and type are normalized cleanly in Horizon metadata
    $blankJob = new ProcessWebhook($payload);
    expect($blankJob->displayName())->toBe('payrex:webhook:unknown')
        ->and($blankJob->tags())->toBe(['payrex', 'payrex:webhook']);

    // SyncJob lock contention throws instead of calling no-op release() and dropping the webhook
    $heldLock = Cache::lock("{$dedupKey}:lock", 60);
    expect($heldLock->get())->toBeTrue();

    $syncQueueJob = Mockery::mock(SyncJob::class);
    $contendedJob = new ProcessWebhook($payload, $dedupKey);
    $contendedJob->setJob($syncQueueJob);

    expect(fn () => $contendedJob->handle(app(CacheFactory::class)))
        ->toThrow(RuntimeException::class, 'lock');

    $heldLock->release();

    // Subclass returning DateTimeInterface from backoff() does not crash TTL extension or mask listener errors
    Event::listen(PaymentIntentSucceeded::class, function (): never {
        throw new RuntimeException('Downstream 503');
    });
    Event::listen(WebhookFailed::class, function (): never {
        throw new RuntimeException('Broken WebhookFailed listener');
    });

    $customBackoffJob = new class(WebhookPayload::make('payment_intent.succeeded'), 'payrex:webhook:evt_dt_backoff', processingTtl: 30, processingToken: 'tok_dt') extends ProcessWebhook
    {
        /** @return list<DateTimeInterface> */
        public function backoff(): array
        {
            return [CarbonImmutable::now()->addSeconds(45)];
        }
    };

    $queueJob = Mockery::mock(QueueJob::class);
    $queueJob->shouldReceive('attempts')->andReturn(1);
    $customBackoffJob->setJob($queueJob);

    Cache::put('payrex:webhook:evt_dt_backoff', WebhookController::processingMarker('tok_dt'), 30);

    expect(fn () => $customBackoffJob->handle(app(CacheFactory::class)))
        ->toThrow(RuntimeException::class, 'Downstream 503');

    // Throwing WebhookFailed listener during failed() is rescued so cleanup completes cleanly
    $customBackoffJob->failed(new RuntimeException('Downstream 503'));
    expect(Cache::has('payrex:webhook:evt_dt_backoff'))->toBeFalse();
});
