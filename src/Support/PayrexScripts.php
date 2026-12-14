<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Support;

use Stringable;

final class PayrexScripts
{
    public const string SCRIPT_URL = 'https://js.payrexhq.com';

    /**
     * Render the official PayRex.js script tag with optional HTML attributes such as a CSP nonce.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function render(array $attributes = []): string
    {
        $parts = ['src="'.self::SCRIPT_URL.'"'];

        foreach ($attributes as $name => $value) {
            if (! is_string($name) || strtolower($name) === 'src' || preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $name) !== 1) {
                continue;
            }

            if ($value === null || $value === false) {
                continue;
            }

            if ($value === true) {
                $parts[] = $name;

                continue;
            }

            if (! is_scalar($value) && ! $value instanceof Stringable) {
                continue;
            }

            $escaped = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $parts[] = "{$name}=\"{$escaped}\"";
        }

        return '<script '.implode(' ', $parts).'></script>';
    }
}
