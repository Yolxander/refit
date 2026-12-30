<?php

namespace Refit\Verification\Checks;

use Refit\Verification\Check;
use Refit\Verification\CheckResult;
use Refit\Verification\VerificationContext;

final class TestSuiteCheck implements Check
{
    public function key(): string
    {
        return 'tests';
    }

    public function run(VerificationContext $context): CheckResult
    {
        if (! is_file($context->abs('artisan')) && ! is_dir($context->abs('vendor/bin'))) {
            return new CheckResult($this->key(), true, false, 'No artisan/binary found — skipping.', available: false);
        }

        $start = microtime(true);
        $result = $context->process->run($context->testCommand(), $context->appPath);

        // A fix must not increase the failure count vs. the recorded baseline
        $baselineFailures = $context->baseline['checks']['tests']['failed_count'] ?? null;
        $failures = $this->failureCount($result->output.$result->errorOutput);
        $regressed = $baselineFailures !== null && $failures > $baselineFailures;

        return new CheckResult(
            check: $this->key(),
            passed: $result->successful() && ! $regressed,
            blocking: true,
            output: $result->successful() ? 'Test suite passed.' : mb_substr($result->output.$result->errorOutput, -2000),
            duration: microtime(true) - $start,
        );
    }

    private function failureCount(string $output): ?int
    {
        if (preg_match('/Failed:\s*(\d+)/', $output, $m) || preg_match('/(\d+)\s+failed/i', $output, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
