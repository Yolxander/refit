<?php

namespace Refit\Analysis\Rules\Security;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Models with no mass-assignment protection and controllers passing
 * $request->all() straight into create/update/fill.
 */
final class MassAssignmentRule implements Analyzer
{
    public function key(): string
    {
        return 'security.mass-assignment';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->inventory->models as $model) {
            if ($model->isUnguarded()) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $model->file, null, $model->basename()),
                    rule: $this->key(),
                    title: sprintf('%s has no $fillable or $guarded', $model->basename()),
                    description: 'The model declares neither $fillable nor $guarded, so mass-assignment protection is undefined.',
                    severity: Severity::High,
                    category: Category::Security,
                    confidence: Confidence::High,
                    file: $model->file,
                    metadata: ['model' => $model->fqcn, 'fixer' => 'fillable-guard'],
                ));
            } elseif ($model->isFullyUnguarded()) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $model->file, null, $model->basename().'-empty-guard'),
                    rule: $this->key(),
                    title: sprintf('%s declares $guarded = []', $model->basename()),
                    description: 'An empty $guarded array permits mass assignment of every column, including id and timestamps.',
                    severity: Severity::Medium,
                    category: Category::Security,
                    confidence: Confidence::High,
                    file: $model->file,
                    metadata: ['model' => $model->fqcn, 'fixer' => 'fillable-guard'],
                ));
            }
        }

        foreach ($context->files->phpFiles() as $file) {
            if (str_starts_with($file->relativePath, 'tests/')) {
                continue;
            }

            foreach ($file->matchAll('/(?:->|::)(?:create|update|fill|forceFill)\(\s*\$request->(?:all|input)\(\)/') as $m) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $file->relativePath, $m['line']),
                    rule: $this->key(),
                    title: 'Request input passed unfiltered to mass assignment',
                    description: sprintf('"%s" on line %d passes $request->all() directly into a model write.', trim($m['match']), $m['line']),
                    severity: Severity::Critical,
                    category: Category::Security,
                    confidence: Confidence::High,
                    file: $file->relativePath,
                    line: $m['line'],
                    evidence: ['code' => trim($m['match'])],
                    metadata: ['fixer' => 'agent'],
                ));
            }
        }

        return $findings;
    }
}
