<?php

namespace Refit\Analysis;

use Illuminate\Support\Collection;

final class RuleRegistry
{
    /** @param  iterable<int, Analyzer>  $analyzers */
    public function __construct(private iterable $analyzers) {}

    /** @return array<int, Analyzer> */
    public function enabled(array $config): array
    {
        $disabled = $config['rules']['disabled'] ?? [];

        $enabled = [];
        foreach ($this->analyzers as $analyzer) {
            if (! in_array($analyzer->key(), $disabled, true)) {
                $enabled[] = $analyzer;
            }
        }

        return $enabled;
    }

    public function run(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($this->enabled($context->config) as $analyzer) {
            try {
                $findings = $findings->merge($analyzer->analyze($context));
            } catch (\Throwable $e) {
                $findings->push(\Refit\Domain\Finding::fromArray([
                    'id' => \Refit\Domain\Finding::makeId($analyzer->key(), null, null, 'error'),
                    'rule' => $analyzer->key(),
                    'title' => 'Rule failed to run',
                    'description' => $e->getMessage(),
                    'severity' => 'info',
                    'category' => 'hygiene',
                    'confidence' => 'low',
                ]));
            }
        }

        return $findings;
    }
}
