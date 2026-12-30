<?php

namespace Refit\Analysis\Adapters;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;
use Refit\Support\ProcessRunner;

/**
 * Ingests PHPStan/Larastan errors as findings using the project's own
 * configuration and level. Capped at 50 — the rescue plan should surface
 * the worst offenders, not drown in a full error dump.
 */
final class LarastanAdapter implements Analyzer
{
    private const MAX_FINDINGS = 50;

    public function __construct(private ProcessRunner $process = new ProcessRunner) {}

    public function key(): string
    {
        return 'analysis.phpstan';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $binary = $context->files->abs('vendor/bin/phpstan');
        if (! is_file($binary)) {
            return collect();
        }

        $result = $this->process->run(
            ['php', $binary, 'analyse', '--error-format=raw', '--no-progress', '--memory-limit=512M'],
            $context->files->appPath,
        );

        if ($result->successful()) {
            return collect();
        }

        $appPath = rtrim($context->files->appPath, '/').'/';
        $findings = collect();

        foreach (explode("\n", $result->output) as $line) {
            if ($findings->count() >= self::MAX_FINDINGS) {
                break;
            }

            // raw format: /abs/path/File.php:line:message
            if (! preg_match('#^(/[^:]+):(\d+):(.+)$#', trim($line), $m)) {
                continue;
            }

            $relative = str_starts_with($m[1], $appPath) ? substr($m[1], strlen($appPath)) : $m[1];

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $relative, (int) $m[2]),
                rule: $this->key(),
                title: mb_strimwidth(trim($m[3]), 0, 80, '…'),
                description: 'phpstan: '.trim($m[3]),
                severity: Severity::Medium,
                category: Category::Reliability,
                confidence: Confidence::High,
                file: $relative,
                line: (int) $m[2],
                metadata: ['fixer' => 'agent'],
            ));
        }

        return $findings;
    }
}
