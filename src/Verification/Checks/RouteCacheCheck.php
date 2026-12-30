<?php

namespace Refit\Verification\Checks;

use Refit\Verification\Check;
use Refit\Verification\CheckResult;
use Refit\Verification\VerificationContext;

/**
 * `route:list` doubles as a boot check: if the application cannot compile
 * its routes, nothing else matters.
 */
final class RouteCacheCheck implements Check
{
    public function key(): string
    {
        return 'routes';
    }

    public function run(VerificationContext $context): CheckResult
    {
        if (! is_file($context->abs('artisan'))) {
            return new CheckResult($this->key(), true, false, 'No artisan — skipping.', available: false);
        }

        $start = microtime(true);
        $result = $context->process->run(['php', 'artisan', 'route:list', '--json'], $context->appPath);

        return new CheckResult(
            check: $this->key(),
            passed: $result->successful() && str_starts_with(ltrim($result->output), '['),
            blocking: true,
            output: $result->successful() ? 'Application boots; routes compile.' : mb_substr($result->output.$result->errorOutput, -1500),
            duration: microtime(true) - $start,
        );
    }
}
