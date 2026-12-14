<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands\Concerns;

/**
 * Determine whether Laravel Prompts can safely prompt the user interactively in the current shell.
 *
 * @internal
 */
trait ChecksInteractivity
{
    /**
     * Determine whether both Symfony input and Laravel Prompts are interactive (accounting for non-TTY shells).
     */
    protected function isPromptsInteractive(): bool
    {
        if (! $this->input->isInteractive()) {
            return false;
        }

        return $this->laravel->runningUnitTests() || (defined('STDIN') && stream_isatty(STDIN));
    }
}
