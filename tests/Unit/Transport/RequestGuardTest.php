<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Transport\RequestGuard;

it('normalizes the methods the PayRex API uses', function (string $given, string $expected) {
    expect(RequestGuard::method($given))->toBe($expected);
})->with([
    ['get', 'GET'],
    ['Post', 'POST'],
    ['PUT', 'PUT'],
    ['delete', 'DELETE'],
]);

it('refuses a method the PayRex API does not use', function (string $method) {
    RequestGuard::method($method);
})->with(['PATCH', 'HEAD', 'OPTIONS', ''])->throws(InvalidArgumentException::class, 'Unsupported HTTP method:');

it('accepts paths on the API base URL', function (string $uri) {
    RequestGuard::path($uri);
})->with([
    '/customers',
    'customers/cus_1',
    '/customers?limit=5&after=cus_1',
    '/things?return=https://shop.test/done',
    '/things?next=//shop.test/done',
])->throwsNoExceptions();

it('refuses a URI that names another host', function (string $uri) {
    RequestGuard::path($uri);
})->with([
    'https://evil.test/steal',
    'http://evil.test/steal?x=1',
    'ftp://evil.test/steal',
    '//evil.test/steal',
    ' //evil.test/steal',
    '\\evil.test/steal',
    'http:evil.test/steal',
    '',
    '   ',
    "/customers\r\nX-Injected: 1",
    '../secret',
    '/../secret',
    '/customers/../secret',
    'customers/..',
    '/payment_intents/%2e%2e/webhooks',
    '/%2E%2E/webhooks',
    '/payment_intents/.%2e/webhooks',
    '/payment_intents/%2e./webhooks',
    '/payment_intents\\..\\webhooks',
    '/payment_intents/%5c../webhooks',
    '/payment_intents/pi_1%00',
    '/customers#frag',
    '/customers?name=Unit#5&limit=1',
    '/payment_intents/..#frag',
    ' /customers',
    '/customers ',
    '/customers/cus 1',
    '/customers?name=Juan ',
    "/customers?name=Juan\r\nX-Injected: 1",
])->throws(InvalidArgumentException::class, 'PayRex request paths must be relative to the API base URL; [');
