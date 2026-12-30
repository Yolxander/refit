<?php

namespace Refit\Analysis\Rules\Testing;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Controllers and models no test file references. The rescue sequence
 * starts with a safety net; this is where it is missing.
 */
final class MissingTestRule implements Analyzer
{
    public function key(): string
    {
        return 'testing.missing-tests';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $tested = $context->inventory->testedClassNames();
        $findings = collect();

        foreach ($context->inventory->controllers as $controller) {
            if (in_array($controller->basename(), $tested, true)) {
                continue;
            }

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $controller->file),
                rule: $this->key(),
                title: sprintf('No test references %s', $controller->basename()),
                description: 'No test file imports or invokes this controller. Add HTTP tests before refactoring it.',
                severity: Severity::Medium,
                category: Category::Testing,
                confidence: Confidence::Medium,
                file: $controller->file,
                metadata: ['fixer' => 'agent', 'phase' => 'safety-net'],
            ));
        }

        foreach ($context->inventory->models as $model) {
            if (in_array($model->basename(), $tested, true)) {
                continue;
            }

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $model->file),
                rule: $this->key(),
                title: sprintf('No test references %s', $model->basename()),
                description: 'No test file references this model.',
                severity: Severity::Low,
                category: Category::Testing,
                confidence: Confidence::Low,
                file: $model->file,
                metadata: ['fixer' => 'agent', 'phase' => 'safety-net'],
            ));
        }

        return $findings;
    }
}
