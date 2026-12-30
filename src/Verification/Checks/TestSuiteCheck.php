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

        // Rescue work starts on red suites: a fix must not increase the
        // failure count vs. the recorded baseline, but a suite that was
        // already failing at the same level does not block the repair.
        $baselineFailures = $context->baseline['checks']['tests']['metrics']['failed_count'] ?? null;
        $failures = $this->failureCount($result->output.$result->errorOutput);

        $passed = $result->successful();
        if (! $passed && $baselineFailures !== null && $failures !== null) {
            $passed = $failures <= $baselineFailures;
        }

        return new CheckResult(
            check: $this->key(),
            passed: $passed,
            blocking: true,
            output: $result->successful() ? 'Test suite passed.' : mb_substr($result->output.$result->errorOutput, -2000),
            duration: microtime(true) - $start,
            metrics: ['failed_count' => $failures],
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
