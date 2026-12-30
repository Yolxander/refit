<?php

namespace Refit\Analysis\Rules\Architecture;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Blade templates issuing queries or writes — business logic that escaped
 * the HTTP layer, a hallmark of generated scaffolds.
 */
final class LogicInBladeRule implements Analyzer
{
    public function key(): string
    {
        return 'architecture.logic-in-blade';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->inventory->views as $view) {
            if (! $view->hasDbCalls && ! $view->hasSideEffects) {
                continue;
            }

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $view->file),
                rule: $this->key(),
                title: sprintf('Blade template %s contains data-layer logic', basename($view->file)),
                description: $view->hasSideEffects
                    ? 'The view performs writes or external calls — move this into a controller action or service.'
                    : 'The view issues database queries directly instead of receiving prepared data.',
                severity: $view->hasSideEffects ? Severity::High : Severity::Medium,
                category: Category::Architecture,
                confidence: Confidence::Medium,
                file: $view->file,
                metadata: ['fixer' => 'agent'],
            ));
        }

        return $findings;
    }
}
