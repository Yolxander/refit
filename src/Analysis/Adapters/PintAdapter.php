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
 * Ingests Pint drift as findings. Style violations are the lowest-value
 * finding but the cheapest fix — the `pint` fixer closes the loop.
 * Silently produces nothing when Pint is not installed in the target.
 */
final class PintAdapter implements Analyzer
{
    public function __construct(private ProcessRunner $process = new ProcessRunner) {}

    public function key(): string
    {
        return 'style.pint-drift';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $binary = $context->files->abs('vendor/bin/pint');
        if (! is_file($binary)) {
            return collect();
        }

        $result = $this->process->run(
            ['php', $binary, '--test', '--format=json'],
            $context->files->appPath,
        );

        if ($result->successful()) {
            return collect();
        }

        $report = json_decode($result->output, true);
        $files = $report['files'] ?? [];

        $findings = collect();
        foreach (array_slice($files, 0, 50) as $file) {
            $path = $file['path'] ?? null;
            if ($path === null) {
                continue;
            }

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $path),
                rule: $this->key(),
                title: sprintf('Code style drift in %s', basename($path)),
                description: 'Pint reports unformatted code: '.implode(', ', array_slice($file['fixers'] ?? [], 0, 5)),
                severity: Severity::Info,
                category: Category::Style,
                confidence: Confidence::High,
                file: $path,
                metadata: ['fixer' => 'pint', 'phase' => 'style'],
            ));
        }

        return $findings;
    }
}
