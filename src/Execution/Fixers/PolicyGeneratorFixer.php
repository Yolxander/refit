<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Generates a deny-by-default policy skeleton for a model that has none.
 * Ownership checks are pre-filled when a user_id column is detectable;
 * everything else denies until a human writes the rule.
 */
final class PolicyGeneratorFixer implements Fixer
{
    public function key(): string
    {
        return 'policy-generator';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        $created = [];
        $notes = [];

        foreach ($context->findings as $finding) {
            if (! in_array($finding->id, $step->findingIds, true)) {
                continue;
            }

            foreach ($finding->evidence['unprotected_models'] ?? [] as $modelName) {
                $policyPath = 'app/Policies/'.$modelName.'Policy.php';

                if (is_file($context->abs($policyPath))) {
                    continue;
                }

                $contents = $this->render($modelName, $context);

                if (! $context->dryRun) {
                    $dir = dirname($context->abs($policyPath));
                    is_dir($dir) || mkdir($dir, 0755, true);
                    file_put_contents($context->abs($policyPath), $contents);
                }

                $created[] = $policyPath;
                $notes[] = "Generated {$policyPath} (deny-by-default — review before merging).";
            }
        }

        return new FixResult(
            status: $context->dryRun ? FixStatus::DryRun : ($created !== [] ? FixStatus::Applied : FixStatus::Skipped),
            filesChanged: $created,
            diff: null,
            notes: $notes !== [] ? $notes : ['No unprotected models resolved from findings.'],
        );
    }

    private function render(string $modelName, FixContext $context): string
    {
        $stub = file_get_contents(dirname(__DIR__, 3).'/resources/stubs/policy.stub');

        $hasOwnership = $context->findings
            ->flatMap(fn ($f) => $f->metadata['model_fillable'] ?? [])
            ->contains('user_id');

        $ownership = $hasOwnership
            ? 'return $user->id === $'.$this->var($modelName).'->user_id;'
            : 'return false; // TODO: define the authorization rule for this action.';

        $userExists = is_file($context->abs('app/Models/User.php'));

        return strtr($stub, [
            '{{ namespace }}' => 'App\\Policies',
            '{{ class }}' => $modelName.'Policy',
            '{{ model_fqcn }}' => 'App\\Models\\'.$modelName,
            '{{ model_class }}' => $modelName,
            '{{ model_var }}' => $this->var($modelName),
            '{{ user_fqcn }}' => $userExists ? 'App\\Models\\User' : 'Illuminate\\Foundation\\Auth\\User',
            '{{ user_class }}' => 'User',
            '{{ view_any_body }}' => 'return false; // TODO: define who may list '.strtolower($modelName).' records.',
            '{{ create_body }}' => 'return false; // TODO: define who may create '.strtolower($modelName).' records.',
            '{{ ownership_body }}' => $ownership,
        ]);
    }

    private function var(string $modelName): string
    {
        return lcfirst($modelName);
    }
}
