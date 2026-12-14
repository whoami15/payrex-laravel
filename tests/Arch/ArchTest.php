<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;

arch('php preset')->preset()->php();

arch('security preset')->preset()->security();

arch('all source files use strict types')
    ->expect('LegionHQ\LaravelPayrex')
    ->toUseStrictTypes();

arch('all events extend PayrexEvent')
    ->expect('LegionHQ\LaravelPayrex\Events')
    ->classes()
    ->toExtend('LegionHQ\LaravelPayrex\Events\PayrexEvent');

arch('all concrete events are final')
    ->expect('LegionHQ\LaravelPayrex\Events')
    ->classes()
    ->toBeFinal()
    ->ignoring('LegionHQ\LaravelPayrex\Events\PayrexEvent');

arch('all api exceptions extend PayrexApiException except WebhookVerificationException')
    ->expect('LegionHQ\LaravelPayrex\Exceptions')
    ->classes()
    ->toExtend('LegionHQ\LaravelPayrex\Exceptions\PayrexApiException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\PayrexException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\InvalidStateException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\InvalidClientSecretException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException');

arch('the billable trait\'s exceptions are logic errors')
    ->expect([
        'LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException',
        'LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException',
    ])
    ->toExtend(LogicException::class)
    ->toBeFinal();

arch('missing secret configuration errors are runtime exceptions, not PayRex failures')
    ->expect([
        'LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException',
        'LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException',
    ])
    ->toExtend(RuntimeException::class)
    ->not->toExtend('LegionHQ\LaravelPayrex\Exceptions\PayrexException')
    ->toBeFinal();

arch('invalid state exceptions are PayRex domain errors')
    ->expect('LegionHQ\LaravelPayrex\Exceptions\InvalidStateException')
    ->toExtend('LegionHQ\LaravelPayrex\Exceptions\PayrexException')
    ->not->toExtend('LegionHQ\LaravelPayrex\Exceptions\PayrexApiException')
    ->toBeFinal();

arch('all resources extend ApiResource')
    ->expect('LegionHQ\LaravelPayrex\Resources')
    ->classes()
    ->toExtend('LegionHQ\LaravelPayrex\Resources\ApiResource');

arch('all concrete resources are final')
    ->expect('LegionHQ\LaravelPayrex\Resources')
    ->classes()
    ->toBeFinal()
    ->ignoring('LegionHQ\LaravelPayrex\Resources\ApiResource');

arch('enums are string-backed')
    ->expect('LegionHQ\LaravelPayrex\Enums')
    ->toBeStringBackedEnums();

arch('no debugging functions in source code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('PayrexEvent is abstract')
    ->expect('LegionHQ\LaravelPayrex\Events\PayrexEvent')
    ->toBeAbstract();

arch('ApiResource is abstract')
    ->expect('LegionHQ\LaravelPayrex\Resources\ApiResource')
    ->toBeAbstract();

arch('all DTOs are readonly')
    ->expect('LegionHQ\LaravelPayrex\Data')
    ->classes()
    ->toBeReadonly()
    ->ignoring('LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator');

arch('all concrete DTOs are final')
    ->expect('LegionHQ\LaravelPayrex\Data')
    ->classes()
    ->toBeFinal()
    ->ignoring('LegionHQ\LaravelPayrex\Data\PayrexObject')
    ->ignoring('LegionHQ\LaravelPayrex\Data\DataObject');

arch('leaf exception classes are final')
    ->expect('LegionHQ\LaravelPayrex\Exceptions')
    ->classes()
    ->toBeFinal()
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\PayrexException')
    ->ignoring('LegionHQ\LaravelPayrex\Exceptions\PayrexApiException');

arch('commands are final')
    ->expect('LegionHQ\LaravelPayrex\Commands')
    ->classes()
    ->toBeFinal();

arch('middleware is final')
    ->expect('LegionHQ\LaravelPayrex\Middleware')
    ->classes()
    ->toBeFinal();

arch('controllers are final')
    ->expect('LegionHQ\LaravelPayrex\Http\Controllers')
    ->classes()
    ->toBeFinal();

arch('PayrexClient is final')
    ->expect('LegionHQ\LaravelPayrex\PayrexClient')
    ->toBeFinal();

arch('transport classes are final')
    ->expect('LegionHQ\LaravelPayrex\Transport')
    ->classes()
    ->toBeFinal();

arch('source code does not use env() directly')
    ->expect('LegionHQ\LaravelPayrex')
    ->not->toUse('env');

arch('source code does not use config() outside service provider')
    ->expect('LegionHQ\LaravelPayrex')
    ->not->toUse('config')
    ->ignoring('LegionHQ\LaravelPayrex\PayrexServiceProvider');

arch('testing helpers are final')
    ->expect('LegionHQ\LaravelPayrex\Testing')
    ->classes()
    ->toBeFinal();

arch('PaymentBuilder is abstract')
    ->expect('LegionHQ\LaravelPayrex\Builders\PaymentBuilder')
    ->toBeAbstract();

arch('concrete builders extend PaymentBuilder and are final')
    ->expect('LegionHQ\LaravelPayrex\Builders')
    ->classes()
    ->toExtend('LegionHQ\LaravelPayrex\Builders\PaymentBuilder')
    ->toBeFinal()
    ->ignoring('LegionHQ\LaravelPayrex\Builders\PaymentBuilder');

arch('source code uses protected rather than private methods')
    ->expect('LegionHQ\LaravelPayrex')
    ->classes()
    ->not->toHavePrivateMethods();

arch('support helpers are final')
    ->expect('LegionHQ\LaravelPayrex\Support')
    ->classes()
    ->toBeFinal();

arch('PayrexRedirect is final and readonly')
    ->expect('LegionHQ\LaravelPayrex\Http\PayrexRedirect')
    ->toBeFinal()
    ->toBeReadonly();

arch('webhook jobs implement ShouldQueue')
    ->expect('LegionHQ\LaravelPayrex\Jobs')
    ->classes()
    ->toImplement(ShouldQueue::class);
