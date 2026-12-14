<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

it('encodes scalar lists with empty brackets', function () {
    expect(urldecode(FormEncoder::encode(['amount' => 10000, 'payment_methods' => ['card', 'gcash']])))
        ->toBe('amount=10000&payment_methods[]=card&payment_methods[]=gcash');
});

it('encodes nested associative arrays with their keys', function () {
    $params = ['payment_method_options' => ['card' => ['capture_type' => 'manual', 'allowed_bins' => ['411111', '422222']]]];

    expect(urldecode(FormEncoder::encode($params)))
        ->toBe('payment_method_options[card][capture_type]=manual&payment_method_options[card][allowed_bins][]=411111&payment_method_options[card][allowed_bins][]=422222');
});

it('keeps numeric keys of associative arrays', function () {
    expect(urldecode(FormEncoder::encode(['metadata' => [123 => 'x', 'order' => 'y']])))
        ->toBe('metadata[123]=x&metadata[order]=y');
});

it('sends an array with integer keys that are not in sequence as a list, in its order', function () {
    $params = [
        'line_items' => [3 => ['name' => 'A', 'amount' => 1, 'quantity' => 1], 7 => ['name' => 'B', 'amount' => 2, 'quantity' => 1]],
        'payment_methods' => [2 => 'gcash', 1 => 'card'],
        'payment_method_options' => ['card' => ['allowed_bins' => [4 => '411111', 9 => '422222']]],
    ];

    expect(urldecode(FormEncoder::encode($params)))
        ->toBe('line_items[][name]=A&line_items[][amount]=1&line_items[][quantity]=1&line_items[][name]=B&line_items[][amount]=2&line_items[][quantity]=1&payment_methods[]=gcash&payment_methods[]=card&payment_method_options[card][allowed_bins][]=411111&payment_method_options[card][allowed_bins][]=422222')
        ->and(FormEncoder::normalize($params)['payment_methods'])->toBe(['gcash', 'card']);
});

it('sends numbers and booleans in metadata as text', function () {
    expect(urldecode(FormEncoder::encode(['metadata' => ['order_id' => 42, 'total' => 999.5, 'gift' => true, 'paid' => false]])))
        ->toBe('metadata[order_id]=42&metadata[total]=999.5&metadata[gift]=true&metadata[paid]=false');
});

it('keeps integer metadata keys that are not in sequence', function () {
    $params = ['metadata' => [3 => 'x', 7 => 'y'], 'payment_settings' => ['metadata' => [5 => 'z']]];

    expect(urldecode(FormEncoder::encode($params)))
        ->toBe('metadata[3]=x&metadata[7]=y&payment_settings[metadata][5]=z')
        ->and(FormEncoder::normalize($params))->toBe($params);
});

it('leads each list element with a key the previous element also has', function () {
    $params = ['line_items' => [
        ['name' => 'A', 'amount' => 1, 'quantity' => 1],
        ['description' => 'for B', 'name' => 'B', 'amount' => 2, 'quantity' => 1],
    ]];

    expect(urldecode(FormEncoder::encode($params)))
        ->toBe('line_items[][name]=A&line_items[][amount]=1&line_items[][quantity]=1&line_items[][name]=B&line_items[][description]=for B&line_items[][amount]=2&line_items[][quantity]=1');
});

it('leaves a list element unchanged when it shares no key with the previous one', function () {
    $params = ['items' => [['a' => 1], ['b' => 2]]];

    expect(urldecode(FormEncoder::encode($params)))->toBe('items[][a]=1&items[][b]=2');
});

it('normalizes enums, dates and nulls recursively', function () {
    $normalized = FormEncoder::normalize([
        'capture_type' => CaptureType::Manual,
        'expires_at' => new DateTimeImmutable('@1800000000'),
        'description' => null,
        'nested' => ['type' => CaptureType::Automatic, 'skip' => null],
        'payment_methods' => ['card', null, 'gcash'],
    ]);

    expect($normalized)->toBe([
        'capture_type' => 'manual',
        'expires_at' => 1800000000,
        'nested' => ['type' => 'automatic'],
        'payment_methods' => ['card', 'gcash'],
    ]);
});

it('encodes booleans as true and false', function () {
    expect(FormEncoder::encode(['flag' => true, 'other' => false]))->toBe('flag=true&other=false');
});

it('url-encodes names and values', function () {
    expect(FormEncoder::encode(['success_url' => 'https://a.test/ok?x=1&y=2', 'name' => 'Juan Dela Cruz']))
        ->toBe('success_url=https%3A%2F%2Fa.test%2Fok%3Fx%3D1%26y%3D2&name=Juan+Dela+Cruz');
});

it('returns an empty string when there is nothing to send', function () {
    expect(FormEncoder::encode([]))->toBe('')
        ->and(FormEncoder::encode(['payment_methods' => [], 'description' => null]))->toBe('');
});

it('keeps the keys of metadata given as a list', function () {
    expect(urldecode(FormEncoder::encode(['metadata' => ['first', 'second'], 'payment_settings' => ['metadata' => ['x']]])))
        ->toBe('metadata[0]=first&metadata[1]=second&payment_settings[metadata][0]=x');
});

it('refuses a value that has no form representation', function () {
    FormEncoder::encode(['amount' => new stdClass]);
})->throws(InvalidArgumentException::class, 'PayRex parameters must be scalars, enums, dates or arrays; stdClass given.');

it('rejects unsupported parameter values during normalize() and handles empty-array keys in list encoding', function () {
    expect(fn () => FormEncoder::normalize(['bad' => new stdClass]))
        ->toThrow(InvalidArgumentException::class, 'stdClass given');

    $encoded = urldecode(FormEncoder::encode([
        'items' => [
            ['tags' => [], 'name' => 'First'],
            ['tags' => ['sale'], 'name' => 'Second'],
        ],
    ]));

    expect($encoded)->toBe('items[][name]=First&items[][name]=Second&items[][tags][]=sale');
});
