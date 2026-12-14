<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Data\BdoInstallmentOptions;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Tests\Models\UserWithPayrexCustomer;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

function encodeForm(array $params): string
{
    return FormEncoder::encodeNormalized(FormEncoder::normalize($params));
}

it('encodes scalar lists with empty brackets', function () {
    expect(urldecode(encodeForm(['amount' => 10000, 'payment_methods' => ['card', 'gcash']])))
        ->toBe('amount=10000&payment_methods[]=card&payment_methods[]=gcash');
});

it('encodes nested associative arrays with their keys', function () {
    $params = ['payment_method_options' => ['card' => ['capture_type' => 'manual', 'allowed_bins' => ['411111', '422222']]]];

    expect(urldecode(encodeForm($params)))
        ->toBe('payment_method_options[card][capture_type]=manual&payment_method_options[card][allowed_bins][]=411111&payment_method_options[card][allowed_bins][]=422222');
});

it('keeps numeric keys of associative arrays', function () {
    expect(urldecode(encodeForm(['metadata' => [123 => 'x', 'order' => 'y']])))
        ->toBe('metadata[123]=x&metadata[order]=y');
});

it('sends an array with integer keys that are not in sequence as a list, in its order', function () {
    $params = [
        'line_items' => [3 => ['name' => 'A', 'amount' => 1, 'quantity' => 1], 7 => ['name' => 'B', 'amount' => 2, 'quantity' => 1]],
        'payment_methods' => [2 => 'gcash', 1 => 'card'],
        'payment_method_options' => ['card' => ['allowed_bins' => [4 => '411111', 9 => '422222']]],
    ];

    expect(urldecode(encodeForm($params)))
        ->toBe('line_items[][name]=A&line_items[][amount]=1&line_items[][quantity]=1&line_items[][name]=B&line_items[][amount]=2&line_items[][quantity]=1&payment_methods[]=gcash&payment_methods[]=card&payment_method_options[card][allowed_bins][]=411111&payment_method_options[card][allowed_bins][]=422222')
        ->and(FormEncoder::normalize($params)['payment_methods'])->toBe(['gcash', 'card']);
});

it('sends an array it does not know as a list when its integer keys have gaps', function () {
    expect(urldecode(encodeForm(['future_list' => [2 => 'a', 5 => 'b']])))->toBe('future_list[]=a&future_list[]=b');
});

it('sends a list with named keys as a list', function (array $params, string $body) {
    expect(urldecode(encodeForm($params)))->toBe($body);
})->with([
    'payment methods' => [['payment_methods' => ['first' => 'card', 'second' => 'gcash']], 'payment_methods[]=card&payment_methods[]=gcash'],
    'webhook events' => [['events' => ['paid' => 'payment_intent.succeeded']], 'events[]=payment_intent.succeeded'],
    'line items' => [['line_items' => ['mug' => ['name' => 'Mug', 'amount' => 100]]], 'line_items[][name]=Mug&line_items[][amount]=100'],
    'card options' => [['card' => CardOptions::make(allowedBins: ['visa' => '411111'], allowedFunding: ['only' => 'credit'])], 'card[allowed_bins][]=411111&card[allowed_funding][]=credit'],
    'BDO installment options' => [['bdo_installment' => BdoInstallmentOptions::make(installmentTypes: ['only' => 'regular'], paymentTerms: ['short' => 3])], 'bdo_installment[installment_types][]=regular&bdo_installment[payment_terms][]=3'],
]);

it('sends numbers and booleans in metadata as text', function () {
    expect(urldecode(encodeForm(['metadata' => ['order_id' => 42, 'total' => 999.5, 'gift' => true, 'paid' => false]])))
        ->toBe('metadata[order_id]=42&metadata[total]=999.5&metadata[gift]=true&metadata[paid]=false');
});

it('keeps integer metadata keys that are not in sequence', function () {
    $params = ['metadata' => [3 => 'x', 7 => 'y'], 'payment_settings' => ['metadata' => [5 => 'z']]];

    expect(urldecode(encodeForm($params)))
        ->toBe('metadata[3]=x&metadata[7]=y&payment_settings[metadata][5]=z')
        ->and(FormEncoder::normalize($params))->toBe($params);
});

it('leads each list element with a key the previous element also has', function () {
    $params = ['line_items' => [
        ['name' => 'A', 'amount' => 1, 'quantity' => 1],
        ['description' => 'for B', 'name' => 'B', 'amount' => 2, 'quantity' => 1],
    ]];

    expect(urldecode(encodeForm($params)))
        ->toBe('line_items[][name]=A&line_items[][amount]=1&line_items[][quantity]=1&line_items[][name]=B&line_items[][description]=for B&line_items[][amount]=2&line_items[][quantity]=1');
});

it('leaves a list element unchanged when it shares no key with the previous one', function () {
    $params = ['items' => [['a' => 1], ['b' => 2]]];

    expect(urldecode(encodeForm($params)))->toBe('items[][a]=1&items[][b]=2');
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
    expect(encodeForm(['flag' => true, 'other' => false]))->toBe('flag=true&other=false');
});

it('url-encodes names and values', function () {
    expect(encodeForm(['success_url' => 'https://a.test/ok?x=1&y=2', 'name' => 'Juan Dela Cruz']))
        ->toBe('success_url=https%3A%2F%2Fa.test%2Fok%3Fx%3D1%26y%3D2&name=Juan+Dela+Cruz');
});

it('returns an empty string when there is nothing to send', function () {
    expect(encodeForm([]))->toBe('')
        ->and(encodeForm(['metadata' => [], 'description' => null]))->toBe('');
});

it('refuses an empty list, because PayRex would read the request as one without the list', function (array $params, string $name) {
    expect(fn () => FormEncoder::normalize($params))->toThrow(
        InvalidArgumentException::class,
        "PayRex parameter [{$name}] is an empty list, which a form request cannot send. Leave it out or give it at least one value.",
    );
})->with([
    'a list' => [['payment_methods' => []], 'payment_methods'],
    'a list of nulls' => [['payment_methods' => [null]], 'payment_methods'],
    'a filtered list of nulls' => [['payment_methods' => [3 => null]], 'payment_methods'],
    'a nested list' => [['payment_method_options' => ['card' => ['allowed_bins' => []]]], 'allowed_bins'],
    'a list of nulls with named keys' => [['payment_methods' => ['first' => null]], 'payment_methods'],
    'a list of items without a value' => [['line_items' => [['name' => null]]], 'line_items'],
    'a parameter the package does not know' => [['brand_new_list' => []], 'brand_new_list'],
]);

it('leaves out a group of fields that is empty', function (array $params) {
    expect(FormEncoder::normalize([...$params, 'amount' => 10000]))->toBe(['amount' => 10000]);
})->with([
    'metadata' => [['metadata' => []]],
    'billing details' => [['billing_details' => []]],
    'an address' => [['billing_details' => ['phone' => null, 'address' => []]]],
    'an address of nulls' => [['billing_details' => ['address' => ['line1' => null]]]],
    'payment method options' => [['payment_method_options' => []]],
    'card and BDO options' => [['payment_method_options' => ['card' => [], 'bdo_installment' => []]]],
    'payment settings' => [['payment_settings' => []]],
    'customer session components' => [['components' => []]],
    'payment element options' => [['components' => ['payment_element' => []]]],
    'an empty data object' => [['billing_details' => BillingDetails::make()]],
    'a group the package does not know' => [['brand_new_group' => ['name' => null]]],
]);

it('refuses an amount with a decimal point, because a price in pesos would be sent as centavos', function (array $params) {
    FormEncoder::normalize($params);
})->with([
    'a whole float' => [['amount' => 3000.0]],
    'a float' => [['amount' => 2999.5]],
    'text' => [['amount' => '3000.00']],
    'an object that prints as text' => [['amount' => Str::of('3000.00')]],
    'in a line item' => [['line_items' => [['name' => 'Order', 'amount' => 3000.0, 'quantity' => 1]]]],
    'a unit price' => [['unit_price' => 3000.0]],
])->throws(InvalidArgumentException::class, 'Send (int) round($pesos * 100) for an amount in pesos');

it('takes a whole number of centavos', function (int|string $amount) {
    expect(encodeForm(['amount' => $amount]))->toBe('amount=299950');
})->with([
    'a number' => 299950,
    'text' => '299950',
]);

it('refuses a quantity that is not a whole number', function (float|string $quantity) {
    FormEncoder::normalize(['line_items' => [['name' => 'Rice', 'amount' => 5000, 'quantity' => $quantity]]]);
})->with([2.5, '2.5', 'two', ''])->throws(InvalidArgumentException::class, 'PayRex quantity must be a whole number;');

it('sends a whole quantity as an integer', function (int|float|string $quantity) {
    expect(FormEncoder::normalize(['quantity' => $quantity]))->toBe(['quantity' => 2]);
})->with([2, 2.0, '2', '2.00']);

it('leaves an amount or quantity in metadata as it is', function () {
    $params = ['metadata' => ['amount' => 2999.5, 'unit_price' => '3000.00', 'quantity' => 2.5]];

    expect(FormEncoder::normalize($params))->toBe($params);
});

it('keeps the keys of metadata given as a list', function () {
    expect(urldecode(encodeForm(['metadata' => ['first', 'second'], 'payment_settings' => ['metadata' => ['x']]])))
        ->toBe('metadata[0]=first&metadata[1]=second&payment_settings[metadata][0]=x');
});

it('refuses a value that has no form representation', function () {
    encodeForm(['amount' => new stdClass]);
})->throws(InvalidArgumentException::class, 'PayRex parameters must be scalars, enums, dates or arrays; stdClass given.');

it('refuses an object that would be sent as its JSON text', function (object $value, string $type) {
    expect(fn () => encodeForm(['value' => $value]))
        ->toThrow(InvalidArgumentException::class, "PayRex parameters must be scalars, enums, dates or arrays; {$type} given.");
})->with([
    'a collection' => [fn () => collect(['card', 'gcash']), Collection::class],
    'a model' => [fn () => new UserWithPayrexCustomer(['name' => 'Juan Dela Cruz']), UserWithPayrexCustomer::class],
]);

it('encodes a list that only a later element has', function () {
    $encoded = urldecode(encodeForm([
        'items' => [
            ['tags' => null, 'name' => 'First'],
            ['tags' => ['sale'], 'name' => 'Second'],
        ],
    ]));

    expect($encoded)->toBe('items[][name]=First&items[][name]=Second&items[][tags][]=sale');
});

it('leads a list element with a nested field when that is the only one it shares with the previous element', function () {
    $body = encodeForm(['items' => [
        ['name' => 'A', 'tags' => ['x']],
        ['sku' => 'B', 'tags' => ['y']],
    ]]);

    expect(urldecode($body))->toBe('items[][name]=A&items[][tags][]=x&items[][tags][]=y&items[][sku]=B');
});

it('leads a list element with a shared text field rather than a shared nested one', function () {
    $body = encodeForm(['items' => [
        ['name' => 'A', 'tags' => ['x']],
        ['sku' => 'B', 'tags' => ['y'], 'name' => 'C'],
    ]]);

    expect(urldecode($body))->toBe('items[][name]=A&items[][tags][]=x&items[][name]=C&items[][sku]=B&items[][tags][]=y');
});
