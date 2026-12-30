<?php

namespace Refit\Verification\Checks;

use Refit\Verification\Check;
use Refit\Verification\CheckResult;
use Refit\Verification\VerificationContext;
use Symfony\Component\Finder\Finder;

/**
 * Static migration safety check. Deliberately does not run
 * migrate:fresh against a real database — that is a user decision.
 */
final class MigrationCheck implements Check
{
    public function key(): string
    {
        return 'migrations';
    }

    public function run(VerificationContext $context): CheckResult
    {
        $dir = $context->abs('database/migrations');
        if (! is_dir($dir)) {
            return new CheckResult($this->key(), true, false, 'No migrations directory — skipping.', available: false);
        }

        $start = microtime(true);
        $problems = [];

        foreach ((new Finder)->files()->name('*.php')->in($dir) as $file) {
            $contents = (string) file_get_contents($file->getRealPath());

            if (! str_contains($contents, 'function up') && ! str_contains($contents, 'Schema::')) {
                $problems[] = basename($file->getFilename()).': no up()/Schema usage detected';
            }

            if (! str_contains($contents, 'function down')) {
                $problems[] = basename($file->getFilename()).': no down() — cannot roll back';
            }
        }

        return new CheckResult(
            check: $this->key(),
            passed: $problems === [],
            blocking: false,
            output: $problems === [] ? 'All migrations are well-formed.' : implode("\n", $problems),
            duration: microtime(true) - $start,
        );
    }
}
