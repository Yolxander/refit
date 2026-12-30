<?php

namespace Refit\Analysis\Rules\Database;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

final class UnsafeMigrationRule implements Analyzer
{
    public function key(): string
    {
        return 'database.unsafe-migration';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->inventory->migrations as $migration) {
            if (! $migration->hasDown || $migration->downIsEmpty) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $migration->file, null, 'down'),
                    rule: $this->key(),
                    title: sprintf('Migration %s cannot be rolled back', basename($migration->file)),
                    description: $migration->hasDown
                        ? 'The down() method is empty — there is no rollback path.'
                        : 'The migration declares no down() method.',
                    severity: Severity::High,
                    category: Category::Database,
                    confidence: Confidence::High,
                    file: $migration->file,
                    metadata: ['fixer' => 'manual'],
                ));
            }

            if ($migration->destructiveOps !== []) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $migration->file, null, 'destructive'),
                    rule: $this->key(),
                    title: sprintf('Migration %s contains destructive operations', basename($migration->file)),
                    description: 'Found: '.implode(', ', $migration->destructiveOps).'. Verify data loss is intended and reversible.',
                    severity: Severity::Medium,
                    category: Category::Database,
                    confidence: Confidence::High,
                    file: $migration->file,
                    evidence: ['operations' => $migration->destructiveOps],
                    metadata: ['fixer' => 'manual'],
                ));
            }
        }

        return $findings;
    }
}
