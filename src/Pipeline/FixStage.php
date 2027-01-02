<?php

namespace Refit\Pipeline;

use Refit\Execution\FixContext;
use Refit\Execution\FixerManager;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Execution\Safety\BranchManager;
use Refit\Execution\Safety\PatchValidator;
use Refit\Execution\Safety\WorkingTreeGuard;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Support\ArtifactStore;
use Refit\Support\ProcessRunner;
use Refit\Verification\VerificationContext;
use Refit\Verification\Verifier;

/**
 * The guarded fix loop: guard → branch → fix → patch validation →
 * verify → commit or revert. Every step produces an artifact, including
 * reverts — a reverted fix is information the client paid for.
 */
final class FixStage
{
    public function __construct(
        private FixerManager $fixers,
        private Verifier $verifier,
        private WorkingTreeGuard $guard = new WorkingTreeGuard,
        private BranchManager $branches = new BranchManager,
        private PatchValidator $patches = new PatchValidator,
        private ProcessRunner $process = new ProcessRunner,
    ) {}

    public function runStep(
        RepairStep $step,
        string $appPath,
        array $config,
        FixContext $context,
        ?ArtifactStore $artifacts = null,
        bool $noGit = false,
        bool $allowDirty = false,
    ): StepOutcome {
        if (! $noGit) {
            $guard = $this->guard->check($appPath, $allowDirty, $config['report']['output_dir'] ?? '.refit');
            if (! $guard->ok) {
                return $this->outcome($step, FixStatus::Skipped, $artifacts, blockReason: $guard->message);
            }
        }

        $base = null;
        $branch = null;
        if (! $noGit && ! $context->dryRun) {
            $base = $this->branches->current($appPath);
            $branch = $this->branches->create($appPath, $config['safety']['branch_prefix'] ?? 'refit/', $step->slug());
        }

        $result = $this->fixers->fix($step, $context);

        // Only an applied change proceeds to validation, verification, and
        // commit. Skipped, failed, and dry-run outcomes leave no trace.
        if ($result->status !== FixStatus::Applied) {
            $this->abandon($appPath, $base, $branch);

            return $this->record($step, $result, [], null, $branch, $artifacts);
        }

        $diff = $result->diff ?? ($noGit ? null : $this->branches->diff($appPath));
        $violations = $this->patches->validate($result->filesChanged, $diff, $step, $config);

        if ($violations !== []) {
            $this->revert($appPath, $step, $noGit, $result->filesChanged);
            $this->abandon($appPath, $base, $branch);

            return $this->record(
                $step,
                new FixResult(FixStatus::Reverted, notes: ['Patch validation failed: '.implode('; ', $violations)]),
                $violations, null, $branch, $artifacts,
            );
        }

        $verification = $step->verifyWith !== []
            ? $this->verifier->run(
                new VerificationContext($appPath, $config, new ProcessRunner((int) ($config['verify']['timeout'] ?? 600)), $artifacts?->readJson('verification.json')),
                $step->verifyWith,
            )
            : null;

        if ($verification !== null && ! $verification->passed()) {
            $this->revert($appPath, $step, $noGit, $result->filesChanged);
            $this->abandon($appPath, $base, $branch);

            return $this->record(
                $step,
                new FixResult(FixStatus::Reverted, $result->filesChanged, $diff, notes: ['Verification failed — change reverted.']),
                [], $verification, $branch, $artifacts,
            );
        }

        if (! $noGit && $branch !== null) {
            if ($result->filesChanged !== []) {
                $this->process->run(array_merge(['git', 'add', '-A', '--'], $result->filesChanged), $appPath);
                $this->process->run(['git', 'commit', '-m', 'refit: '.$step->title, '--no-verify'], $appPath);
            }

            // Return to the base branch: each step is an independent PR.
            $this->process->run(['git', 'checkout', $base ?: 'main'], $appPath);
        }

        return $this->record($step, new FixResult(
            status: $result->status,
            filesChanged: $result->filesChanged,
            diff: $diff,
            branch: $branch,
            notes: $result->notes,
        ), [], $verification, $branch, $artifacts);
    }

    /**
     * Fixers whose repairs are mechanical enough to share one branch.
     * Judgment fixers (agent, manual) always get individual PRs.
     */
    public const BATCHABLE_FIXERS = ['pint', 'rector', 'fillable-guard', 'policy-generator', 'composer'];

    /**
     * Apply several steps of one fixer on a single shared branch — one PR
     * per fixer instead of one PR per file. Every step is still validated,
     * verified, committed, or reverted individually inside the batch, so a
     * bad step does not poison the good ones.
     *
     * @param  array<int, RepairStep>  $steps
     * @return array<int, StepOutcome>
     */
    public function runBatch(
        array $steps,
        string $fixer,
        string $appPath,
        array $config,
        FixContext $context,
        ?ArtifactStore $artifacts = null,
        bool $allowDirty = false,
    ): array {
        $guard = $this->guard->check($appPath, $allowDirty, $config['report']['output_dir'] ?? '.refit');
        if (! $guard->ok) {
            return array_map(
                fn (RepairStep $step) => $this->outcome($step, FixStatus::Skipped, $artifacts, blockReason: $guard->message),
                $steps,
            );
        }

        $base = $this->branches->current($appPath);
        $branch = $this->branches->create($appPath, $config['safety']['branch_prefix'] ?? 'refit/', 'batch-'.$fixer);

        if ($branch === null) {
            return array_map(
                fn (RepairStep $step) => $this->outcome($step, FixStatus::Failed, $artifacts, blockReason: 'Could not create the batch branch.'),
                $steps,
            );
        }

        $outcomes = [];

        foreach ($steps as $step) {
            $result = $this->fixers->fix($step, $context);

            if ($result->status !== FixStatus::Applied) {
                $outcomes[] = $this->record($step, $result, [], null, $branch, $artifacts);

                continue;
            }

            $diff = $result->diff ?? $this->branches->diff($appPath);
            $violations = $this->patches->validate($result->filesChanged, $diff, $step, $config);

            if ($violations !== []) {
                $this->revert($appPath, $step, false, $result->filesChanged);
                $outcomes[] = $this->record(
                    $step,
                    new FixResult(FixStatus::Reverted, notes: ['Patch validation failed: '.implode('; ', $violations)]),
                    $violations, null, $branch, $artifacts,
                );

                continue;
            }

            $verification = $step->verifyWith !== []
                ? $this->verifier->run(
                    new VerificationContext($appPath, $config, new ProcessRunner((int) ($config['verify']['timeout'] ?? 600)), $artifacts?->readJson('verification.json')),
                    $step->verifyWith,
                )
                : null;

            if ($verification !== null && ! $verification->passed()) {
                $this->revert($appPath, $step, false, $result->filesChanged);
                $outcomes[] = $this->record(
                    $step,
                    new FixResult(FixStatus::Reverted, $result->filesChanged, $diff, notes: ['Verification failed — change reverted.']),
                    [], $verification, $branch, $artifacts,
                );

                continue;
            }

            if ($result->filesChanged !== []) {
                $this->process->run(array_merge(['git', 'add', '-A', '--'], $result->filesChanged), $appPath);
                $this->process->run(['git', 'commit', '-m', 'refit: '.$step->title, '--no-verify'], $appPath);
            }

            $outcomes[] = $this->record($step, new FixResult(
                status: $result->status,
                filesChanged: $result->filesChanged,
                diff: $diff,
                branch: $branch,
                notes: $result->notes,
            ), [], $verification, $branch, $artifacts);
        }

        // Return to the base branch: the batch is one PR, like any step branch.
        $this->process->run(['git', 'checkout', $base ?: 'main'], $appPath);

        return $outcomes;
    }

    /**
     * Leave a step branch that produced nothing: restore the base branch
     * and remove the empty step branch.
     */
    private function abandon(string $appPath, ?string $base, ?string $branch): void
    {
        if ($branch === null) {
            return;
        }

        $this->process->run(['git', 'checkout', $base ?: 'main'], $appPath);
        $this->process->run(['git', 'branch', '-D', $branch], $appPath);
    }

    private function revert(string $appPath, RepairStep $step, bool $noGit, array $filesChanged = []): void
    {
        if (! $noGit) {
            // union: a violating fixer may have written outside its declared
            // scope, and those files must be removed too
            $this->branches->revert($appPath, array_values(array_unique(array_merge($step->declaredFiles, $filesChanged))));
        }
    }

    private function outcome(RepairStep $step, FixStatus $status, ?ArtifactStore $artifacts, ?string $blockReason = null): StepOutcome
    {
        return $this->record(
            $step,
            new FixResult($status, notes: [$blockReason ?? 'skipped']),
            [], null, null, $artifacts, $blockReason,
        );
    }

    private function record(
        RepairStep $step,
        FixResult $result,
        array $violations,
        $verification,
        ?string $branch,
        ?ArtifactStore $artifacts,
        ?string $blockReason = null,
    ): StepOutcome {
        $outcome = new StepOutcome($step, $result, $violations, $verification, $branch, $blockReason);
        $artifacts?->write('steps/'.$step->id.'.json', json_encode($outcome->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $outcome;
    }
}
