<?php

namespace Refit\Console\Wizard;

/**
 * Laravel Prompts backend. Only instantiated when the functions exist —
 * refit does not require laravel/prompts itself, but every full Laravel
 * application ships it.
 */
final class PromptsIO implements WizardIO
{
    public static function supported(): bool
    {
        return function_exists('Laravel\Prompts\select') && function_exists('Laravel\Prompts\confirm');
    }

    public function select(string $prompt, array $options, ?string $default = null): string
    {
        return (string) call_user_func('Laravel\Prompts\select', $prompt, $options, $default);
    }

    public function confirm(string $question, bool $default = false): bool
    {
        return (bool) call_user_func('Laravel\Prompts\confirm', $question, $default);
    }
}
