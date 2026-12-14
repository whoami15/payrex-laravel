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
])->throws(InvalidArgumentException::class, 'PayRex request paths must be relative to the API base URL.');
