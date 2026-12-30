<?php

namespace Refit\Analysis\Rules\Database;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Loops that dereference relationships on models queried without eager
 * loading — the classic AI-generated N+1.
 */
final class NPlusOneRule implements Analyzer
{
    public function key(): string
    {
        return 'database.n-plus-one';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();
        $models = array_filter(
            $context->inventory->models,
            fn ($m) => $m->relationships !== [],
        );

        foreach ($context->files->phpFiles() as $file) {
            if (str_starts_with($file->relativePath, 'tests/')) {
                continue;
            }

            if (! $file->contains('/foreach\s*\(/') && ! $file->contains('/@foreach/')) {
                continue;
            }

            foreach ($models as $model) {
                $base = $model->basename();

                // Model::all() or a query chain terminating in get/paginate/first/cursor
                $direct = '/\b'.$base.'::all\s*\(/';
                $chain = '/\b'.$base.'::(?:where|query|orderBy|join|select|with|whereIn|whereNull|latest|oldest)\b[\s\S]*?->(?:get|paginate|first|all|cursor)\s*\(/';

                if (! $file->contains($direct) && ! $file->contains($chain)) {
                    continue;
                }

                $hasEagerLoad = (bool) preg_match('/\b'.$base.'::[^;]*->with\s*\(/', $file->contents);
                $dereferenced = array_values(array_filter(
                    $model->relationships,
                    fn (string $rel) => $file->contains('/->'.$rel.'(?:\(|->|\b)/'),
                ));

                if ($dereferenced === [] || $hasEagerLoad) {
                    continue;
                }

                $line = $file->matchAll('/foreach\s*\(|@foreach/')[0]['line'] ?? null;

                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $file->relativePath, $line, $base),
                    rule: $this->key(),
                    title: sprintf('Likely N+1: %s relationships accessed in loop', $base),
                    description: sprintf(
                        '%s queries %s without ->with() while the loop accesses: %s.',
                        $file->relativePath,
                        $base,
                        implode(', ', $dereferenced),
                    ),
                    severity: Severity::Medium,
                    category: Category::Database,
                    confidence: Confidence::Medium,
                    file: $file->relativePath,
                    line: $line,
                    evidence: ['model' => $model->fqcn, 'relationships' => $dereferenced],
                    metadata: ['fixer' => 'agent'],
                ));
            }
        }

        return $findings;
    }
}
