<?php

namespace Refit\Verification\Checks;

use Refit\Verification\Check;
use Refit\Verification\CheckResult;
use Refit\Verification\VerificationContext;

final class ComposerAuditCheck implements Check
{
    public function key(): string
    {
        return 'composer-audit';
    }

    public function run(VerificationContext $context): CheckResult
    {
        if (! is_file($context->abs('composer.lock'))) {
            return new CheckResult($this->key(), true, false, 'No composer.lock — skipping.', available: false);
        }

        $start = microtime(true);
        $result = $context->process->run(['composer', 'audit', '--format=plain', '--no-interaction'], $context->appPath);

        return new CheckResult(
            check: $this->key(),
            passed: $result->successful(),
            blocking: false,
            output: mb_substr($result->output.$result->errorOutput, -2000),
            duration: microtime(true) - $start,
        );
    }
}
