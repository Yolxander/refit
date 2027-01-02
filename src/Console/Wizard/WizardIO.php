<?php

namespace Refit\Console\Wizard;

/**
 * Minimal prompt abstraction so the guided flow is testable and can
 * fall back when Laravel Prompts is unavailable or the terminal is
 * not interactive.
 */
interface WizardIO
{
    /**
     * @param  array<string, string>  $options  key => label
     * @return string the selected key
     */
    public function select(string $prompt, array $options, ?string $default = null): string;

    public function confirm(string $question, bool $default = false): bool;
}
