<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use ArrayAccess;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;
use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * @implements ArrayAccess<string, mixed>
 */
final readonly class RecordedRequest implements ArrayAccess
{
    protected SensitiveParameterValue $secretKey;

    /** @param  array<string, mixed>  $params */
    public function __construct(
        public string $method,
        public string $path,
        public array $params = [],
        #[SensitiveParameter]
        ?string $secretKey = null,
    ) {
        $this->secretKey = new SensitiveParameterValue($secretKey);
    }

    /**
     * Get the key given to withSecretKey(), or null for the configured key.
     */
    public function secretKey(): ?string
    {
        /** @var string|null */
        return $this->secretKey->getValue();
    }

    public function is(string $method, string $pathPattern): bool
    {
        if (strtoupper($method) !== $this->method) {
            return false;
        }

        return Str::is(ltrim($pathPattern, '/'), $this->path);
    }

    /**
     * Determine if the request was sent with the given parameters.
     *
     * Keys may be dot paths into nested parameters (`metadata.order_id`).
     * Values are compared as the text the request carries, so 7 matches
     * "7", true matches "true", an enum its value and a date its Unix
     * timestamp; a null value means the parameter was not sent. Parameters
     * not listed are ignored, but an array value must match whole: use a
     * dot path to check one entry.
     *
     * @param  array<string, mixed>  $params
     */
    public function hasParams(array $params): bool
    {
        foreach ($params as $key => $expected) {
            $parent = str_contains(".{$key}", '.metadata.') ? 'metadata' : null;
            $expected = Arr::first(FormEncoder::normalize([Str::afterLast($key, '.') => $expected], $parent));

            if ($expected === null) {
                if (Arr::has($this->params, $key)) {
                    return false;
                }

                continue;
            }

            if (! Arr::has($this->params, $key)) {
                return false;
            }

            if (! $this->sameValue($expected, Arr::get($this->params, $key))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine if the request was sent with exactly the given parameters and no others.
     *
     * Values are compared as in hasParams(): as the text the request
     * carries, with named keys in any order and lists in order. Keys are
     * parameter names, not dot paths, and a parameter given as null is one
     * that must not have been sent.
     *
     * @param  array<string, mixed>  $params
     */
    public function hasExactParams(array $params): bool
    {
        return $this->sameValue(FormEncoder::normalize($params), $this->params);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->params[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->params[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('Recorded requests are immutable.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('Recorded requests are immutable.');
    }

    /**
     * Compare an expected value with a sent one: by the text PayRex receives for scalars, and key by key for arrays, so the order of named keys does not matter.
     */
    protected function sameValue(mixed $expected, mixed $actual): bool
    {
        if (! is_array($expected)) {
            if (is_array($actual)) {
                return false;
            }

            return FormEncoder::stringify($expected) === FormEncoder::stringify($actual);
        }

        if (! is_array($actual)) {
            return false;
        }

        if (count($expected) !== count($actual)) {
            return false;
        }

        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $actual)) {
                return false;
            }

            if (! $this->sameValue($value, $actual[$key])) {
                return false;
            }
        }

        return true;
    }
}
