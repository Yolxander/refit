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
        // artisan exports the app's .env into the process environment, and
        // phpunit.xml <env> entries do not override variables that already
        // exist. Scrub exactly the variables phpunit.xml declares so the
        // nested test run behaves like a standalone one.
        $result = $context->process->run($context->testCommand(), $context->appPath, $this->phpunitEnvScrub($context->appPath));

        // Rescue work starts on red suites: a fix must not increase the
        // failure count vs. the recorded baseline, but a suite that was
        // already failing at the same level does not block the repair.
        $baselineFailures = $context->baseline['checks']['tests']['metrics']['failed_count'] ?? null;
        $failures = $this->failureCount($result->output.$result->errorOutput);

        file_put_contents('/tmp/refit-testdump.txt', "OUT:\n".$result->output."\nERR:\n".$result->errorOutput."\nEXIT:".var_export($result->successful(), true));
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
        // PHPUnit 11/12 machine-readable output (piped/non-TTY): a JSON line
        // per tool, e.g. {"tool":"phpunit","result":"failed","failed":2,...}
        foreach (explode("\n", $output) as $line) {
            $decoded = json_decode(trim($line), true);
            if (is_array($decoded) && isset($decoded['failed']) && is_numeric($decoded['failed'])) {
                return (int) $decoded['failed'];
            }
        }

        if (preg_match('/Failed:\s*(\d+)/', $output, $m) || preg_match('/(\d+)\s+failed/i', $output, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Variable names declared as <env> in phpunit.xml / phpunit.xml.dist,
     * each mapped to false so Symfony Process unsets them in the child.
     *
     * @return array<string, false>
     */
    private function phpunitEnvScrub(string $appPath): array
    {
        foreach (['phpunit.xml', 'phpunit.xml.dist'] as $file) {
            $path = $appPath.'/'.$file;
            if (! is_file($path)) {
                continue;
            }

            preg_match_all('/<env\s+name="([^"]+)"/', (string) file_get_contents($path), $m);
            if ($m[1] !== []) {
                return array_fill_keys($m[1], false);
            }
        }

        return [];
    }
}
