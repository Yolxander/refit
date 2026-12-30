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
 * Three or more controllers exposing an identical CRUD method surface —
 * generated scaffolding that should be unified or at least flagged.
 */
final class DuplicateCrudRule implements Analyzer
{
    private const CRUD = ['index', 'store', 'show', 'update', 'destroy'];

    public function key(): string
    {
        return 'architecture.duplicate-crud';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $groups = [];

        foreach ($context->inventory->controllers as $controller) {
            $methods = $controller->publicMethods;
            sort($methods);

            if (count(array_intersect($methods, self::CRUD)) >= 4) {
                $groups[implode(',', $methods)][] = $controller->file;
            }
        }

        $findings = collect();
        foreach ($groups as $signature => $files) {
            if (count($files) < 3) {
                continue;
            }

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), null, null, $signature),
                rule: $this->key(),
                title: sprintf('%d controllers share an identical CRUD surface', count($files)),
                description: 'Controllers: '.implode(', ', array_map('basename', $files)).'. Likely generated scaffolding; consider a shared base or resource abstraction.',
                severity: Severity::Low,
                category: Category::Architecture,
                confidence: Confidence::Medium,
                evidence: ['files' => $files],
                metadata: ['fixer' => 'agent'],
            ));
        }

        return $findings;
    }
}
