<?php

namespace Refit\Verification\Checks;

use Refit\Verification\Check;
use Refit\Verification\CheckResult;
use Refit\Verification\VerificationContext;

final class LarastanCheck implements Check
{
    public function key(): string
    {
        return 'larastan';
    }

    public function run(VerificationContext $context): CheckResult
    {
        $binary = $context->abs('vendor/bin/phpstan');
        if (! is_file($binary)) {
            return new CheckResult($this->key(), true, false, 'phpstan not installed — skipping.', available: false);
        }

        $start = microtime(true);
        $result = $context->process->run(
            ['php', $binary, 'analyse', '--error-format=raw', '--no-progress', '--memory-limit=512M'],
            $context->appPath,
        );

        return new CheckResult(
            check: $this->key(),
            passed: $result->successful(),
            blocking: true,
            output: mb_substr($result->output.$result->errorOutput, -2000),
            duration: microtime(true) - $start,
        );
    }
}
