<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;
use Refit\Execution\FixStatus;
use Refit\Pipeline\FixStage;
use Refit\Planning\ValueObjects\RepairStep;

class FixCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:fix
        {--path= : Application root}
        {--step= : Run one step by id or sequence number}
        {--only= : Limit to one fixer key}
        {--all : Attempt every step in sequence}
        {--dry-run : Preview without writing changes}
        {--allow-dirty : Allow a dirty working tree}
        {--no-git : Skip git guardrails (no branch, no clean revert)}
        {--yes : Auto-approve steps flagged requires_approval}
        {--batch : Share one branch per fixer instead of one branch per file}';

    protected $description = 'Apply repair steps through the guarded fix loop';

    public function handle(): int
    {
        $runner = $this->runnerFor($this->option('path'));
        $audit = $runner->audit();
        $plan = $runner->plan($audit);

        $steps = $this->selectSteps($plan->steps());
        if ($steps === []) {
            $this->components->warn('No steps selected. Run `refit:plan` to inspect the plan.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $noGit = (bool) $this->option('no-git');
        $allowDirty = (bool) $this->option('allow-dirty');

        if ($this->option('batch') && ! $dryRun && ! $noGit) {
            return $this->handleBatch($runner, $steps, $audit, $allowDirty);
        }

        foreach ($steps as $step) {
            if ($step->requiresApproval && ! $dryRun && ! $this->option('yes')
                && ! $this->components->confirm("Step {$step->sequence} is {$step->risk->value} risk: {$step->title}. Apply?")) {
                $this->components->twoColumnDetail("Step {$step->sequence}", '<comment>skipped</comment>');

                continue;
            }

            $outcome = $runner->fix($step, $audit->findings, $dryRun, $noGit, $allowDirty);
            $this->reportOutcome($step, $outcome);

            // Stop at the first revert — the queue pauses for human review
            if ($outcome->result->status === FixStatus::Reverted) {
                $this->components->error('Change reverted. Stopping the queue — review .refit/steps/ for details.');
                break;
            }
        }

        return self::SUCCESS;
    }

    /**
     * One branch per mechanical fixer: batchable steps run grouped,
     * judgment steps (agent, manual) are reported for individual handling.
     *
     * @param  array<int, RepairStep>  $steps
     */
    private function handleBatch($runner, array $steps, $audit, bool $allowDirty): int
    {
        $batchable = [];
        $individual = [];

        foreach ($steps as $step) {
            if (in_array($step->fixer, FixStage::BATCHABLE_FIXERS, true) && ! $step->requiresApproval) {
                $batchable[$step->fixer][] = $step;
            } elseif (in_array($step->fixer, FixStage::BATCHABLE_FIXERS, true) && $this->option('yes')) {
                $batchable[$step->fixer][] = $step;
            } else {
                $individual[] = $step;
            }
        }

        foreach ($batchable as $fixer => $group) {
            $this->components->info(sprintf('Batching %d %s steps on one branch…', count($group), $fixer));

            foreach ($runner->fixBatch($group, $fixer, $audit->findings, $allowDirty) as $outcome) {
                $this->reportOutcome($outcome->step, $outcome);
            }
        }

        foreach ($individual as $step) {
            $this->components->twoColumnDetail(
                "Step {$step->sequence} <fg=gray>{$step->title}</>",
                '<comment>individual</>',
            );
        }

        if ($individual !== []) {
            $this->components->warn(count($individual).' judgment or approval-gated steps need individual runs (refit:fix --step=N or the refit wizard).');
        }

        return self::SUCCESS;
    }

    /** @param  array<int, RepairStep>  $steps */
    private function selectSteps(array $steps): array
    {
        if ($id = $this->option('step')) {
            return array_values(array_filter($steps, fn (RepairStep $s) => $s->id === $id || (string) $s->sequence === $id));
        }

        if ($only = $this->option('only')) {
            return array_values(array_filter($steps, fn (RepairStep $s) => $s->fixer === $only));
        }

        return $this->option('all') ? $steps : array_slice($steps, 0, 1);
    }

    private function reportOutcome(RepairStep $step, $outcome): void
    {
        $status = $outcome->result->status->value;
        $label = match ($outcome->result->status) {
            FixStatus::Applied => '<info>applied</info>',
            FixStatus::DryRun => '<info>dry-run</info>',
            FixStatus::Reverted => '<error>reverted</error>',
            FixStatus::Failed => '<error>failed</error>',
            default => '<comment>skipped</comment>',
        };

        $this->components->twoColumnDetail("Step {$step->sequence} <fg=gray>{$step->title}</>", $label);

        foreach ($outcome->result->notes as $note) {
            $note !== '' && $this->line("  <fg=gray>{$note}</>");
        }
    }
}
