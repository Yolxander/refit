<?php

namespace Refit\Analysis\Rules\Architecture;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

final class FatControllerRule implements Analyzer
{
    public function key(): string
    {
        return 'architecture.fat-controller';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();
        $maxLoc = $context->threshold('fat_controller_loc', 200);
        $maxMethods = $context->threshold('fat_controller_methods', 10);

        foreach ($context->inventory->controllers as $controller) {
            $overLoc = $controller->loc > $maxLoc;
            $overMethods = count($controller->publicMethods) > $maxMethods;

            if (! $overLoc && ! $overMethods) {
                continue;
            }

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $controller->file),
                rule: $this->key(),
                title: sprintf('%s is doing too much', $controller->basename()),
                description: sprintf(
                    '%d lines and %d public methods (limits: %d / %d). Extract actions or services.',
                    $controller->loc,
                    count($controller->publicMethods),
                    $maxLoc,
                    $maxMethods,
                ),
                severity: Severity::Medium,
                category: Category::Architecture,
                confidence: Confidence::High,
                file: $controller->file,
                evidence: ['loc' => $controller->loc, 'methods' => $controller->publicMethods],
                metadata: ['fixer' => 'agent'],
            ));
        }

        return $findings;
    }
}
