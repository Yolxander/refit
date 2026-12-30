<?php

namespace Refit\Verification\Checks;

use Refit\Verification\Check;
use Refit\Verification\CheckResult;
use Refit\Verification\VerificationContext;

final class PintCheck implements Check
{
    public function key(): string
    {
        return 'pint';
    }

    public function run(VerificationContext $context): CheckResult
    {
        $binary = $context->abs('vendor/bin/pint');
        if (! is_file($binary)) {
            return new CheckResult($this->key(), true, false, 'pint not installed — skipping.', available: false);
        }

        $start = microtime(true);
        $result = $context->process->run(['php', $binary, '--test'], $context->appPath);

        return new CheckResult(
            check: $this->key(),
            passed: $result->successful(),
            blocking: false,
            output: mb_substr($result->output, -1000),
            duration: microtime(true) - $start,
        );
    }
}
