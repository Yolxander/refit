<?php

namespace Refit\Analysis\Rules\Reliability;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

final class DebugLeftoverRule implements Analyzer
{
    public function key(): string
    {
        return 'reliability.debug-leftovers';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->files->phpFiles() as $file) {
            if (str_starts_with($file->relativePath, 'tests/')) {
                continue;
            }

            foreach ($file->matchAll('/\b(dd|dump|var_dump|print_r|ray)\s*\(/') as $m) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $file->relativePath, $m['line']),
                    rule: $this->key(),
                    title: sprintf('Debug call %s() left in code', $m['groups'][1]),
                    description: sprintf('Line %d contains a debugging statement that will halt or pollute output.', $m['line']),
                    severity: Severity::Low,
                    category: Category::Reliability,
                    confidence: Confidence::High,
                    file: $file->relativePath,
                    line: $m['line'],
                    metadata: ['fixer' => 'agent'],
                ));
            }
        }

        return $findings;
    }
}
