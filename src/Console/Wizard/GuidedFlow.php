<?php

namespace Refit\Console\Wizard;

use Refit\Domain\AuditResult;
use Refit\Domain\Finding;
use Refit\Execution\FixStatus;
use Refit\Pipeline\FixStage;
use Refit\Pipeline\RescueRunner;
use Refit\Pipeline\StepOutcome;
use Refit\Planning\ValueObjects\RepairPlan;
use Refit\Planning\ValueObjects\RepairStep;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The interactive rescue session: audit once, then let the developer
 * drill into findings, preview and apply repair steps, run verification,
 * and export the report — one small screen at a time instead of one
 * giant dump.
 */
final class GuidedFlow
{
    private ?AuditResult $audit = null;

    private ?RepairPlan $plan = null;

    /** @var array<string, string> step id => outcome status, for this session */
    private array $sessionOutcomes = [];

    public function __construct(
        private RescueRunner $runner,
        private WizardIO $io,
        private OutputInterface $output,
    ) {}

    public function run(): int
    {
        $audit = $this->audit();
        $this->printSummary($audit);

        if ($audit->total() === 0) {
            $this->output->writeln('<info>No findings — the application looks clean.</info>');

            return $this->verifyMenu();
        }

        while (true) {
            $this->output->writeln('<fg=gray>'.$this->plan()->count().' repair steps queued</>');

            $choice = $this->io->select('What would you like to do?', [
                'findings' => 'Review findings',
                'plan' => 'Explore the repair plan',
                'batch' => 'Apply mechanical fixes (batched — one branch per fixer)',
                'verify' => 'Run verification / save baseline',
                'report' => 'Generate a report',
                'exit' => 'Exit',
            ], 'findings');

            match ($choice) {
                'findings' => $this->browseFindings($audit),
                'plan' => $this->browsePlan(),
                'batch' => $this->batchMenu($audit),
                'verify' => $this->verifyMenu(),
                'report' => $this->reportMenu($audit),
                default => null,
            };

            if ($choice === 'exit') {
                return 0;
            }
        }
    }

    // ------------------------------------------------------------------

    private function audit(): AuditResult
    {
        return $this->audit ??= $this->runner->audit();
    }

    private function plan(): RepairPlan
    {
        return $this->plan ??= $this->runner->plan($this->audit());
    }

    public function printSummary(AuditResult $audit): void
    {
        $counts = $audit->severityCounts();
        $parts = [];
        foreach (['critical', 'high', 'medium', 'low', 'info'] as $sev) {
            if (($counts[$sev] ?? 0) > 0) {
                $parts[] = $counts[$sev].' '.$sev;
            }
        }

        $this->output->writeln('');
        $this->output->writeln(sprintf(
            '<info>Refit</info> — %d findings in %d files%s',
            $audit->total(),
            $audit->filesAffected(),
            $parts !== [] ? ' <fg=gray>('.implode(' · ', $parts).')</>' : '',
        ));
        $this->output->writeln('');
    }

    // ------------------------------------------------------------ findings

    private function browseFindings(AuditResult $audit): void
    {
        $rank = array_flip(['critical', 'high', 'medium', 'low', 'info']);
        $sorted = $audit->findings->sortBy(fn (Finding $f) => $rank[$f->severity->value] ?? 99)->values();

        while (true) {
            $options = [];
            foreach ($sorted as $i => $finding) {
                $label = sprintf(
                    '[%s] %s <fg=gray>(%s)</>',
                    str_pad($finding->severity->value, 8),
                    mb_strimwidth($finding->title, 0, 70, '…'),
                    ($finding->file ?? '-').($finding->line ? ':'.$finding->line : ''),
                );
                // strip tags: prompts render plain labels
                $options[(string) $i] = strip_tags($label);
            }
            $options['back'] = '← Back';

            $choice = $this->io->select('Pick a finding to inspect', $options, 'back');
            if ($choice === 'back') {
                return;
            }

            $this->showFinding($sorted[(int) $choice]);
        }
    }

    private function showFinding(Finding $finding): void
    {
        $this->output->writeln('');
        $this->output->writeln('<info>'.$finding->title.'</info>');
        $this->output->writeln('  <fg=gray>rule</>      '.$finding->rule);
        $this->output->writeln('  <fg=gray>severity</>  '.$finding->severity->value.' · '.$finding->category->value.' · confidence '.$finding->confidence->value);
        if ($finding->file !== null) {
            $this->output->writeln('  <fg=gray>location</>  '.$finding->file.($finding->line ? ':'.$finding->line : ''));
        }
        if ($finding->description !== '') {
            $this->output->writeln('');
            $this->output->writeln('  '.$finding->description);
        }
        foreach ($finding->evidence as $key => $value) {
            if (is_scalar($value)) {
                $this->output->writeln(sprintf('  <fg=gray>%s</> %s', $key, mb_strimwidth((string) $value, 0, 100, '…')));
            }
        }
        $this->output->writeln('');
    }

    // ---------------------------------------------------------------- plan

    private function browsePlan(): void
    {
        $plan = $this->plan();

        if ($plan->count() === 0) {
            $this->output->writeln('<comment>No repair steps — nothing actionable in the plan.</comment>');

            return;
        }

        while (true) {
            $options = [];
            foreach ($plan->steps() as $step) {
                $done = isset($this->sessionOutcomes[$step->id])
                    ? ' ✓ '.$this->sessionOutcomes[$step->id]
                    : '';
                $options[$step->id] = sprintf(
                    '#%d [%s] %s — %s%s',
                    $step->sequence,
                    $step->risk->value,
                    mb_strimwidth($step->title, 0, 60, '…'),
                    $step->fixer,
                    $done,
                );
            }
            $options['back'] = '← Back';

            $choice = $this->io->select('Pick a step', $options, 'back');
            if ($choice === 'back') {
                return;
            }

            $step = collect($plan->steps())->firstWhere('id', $choice);
            if ($step !== null) {
                $this->stepMenu($step);
            }
        }
    }

    private function stepMenu(RepairStep $step): void
    {
        $this->output->writeln('');
        $this->output->writeln('<info>Step '.$step->sequence.': '.$step->title.'</info>');
        $this->output->writeln('  <fg=gray>fixer</>     '.$step->fixer.' · risk '.$step->risk->value);
        if ($step->rationale !== '') {
            $this->output->writeln('  <fg=gray>why</>       '.mb_strimwidth($step->rationale, 0, 110, '…'));
        }
        if ($step->declaredFiles !== []) {
            $this->output->writeln('  <fg=gray>files</>     '.implode(', ', array_slice($step->declaredFiles, 0, 4)).(count($step->declaredFiles) > 4 ? ' …' : ''));
        }
        if ($step->verifyWith !== []) {
            $this->output->writeln('  <fg=gray>verified</>  '.implode(', ', $step->verifyWith));
        }
        $this->output->writeln('');

        $action = $this->io->select('Action for step '.$step->sequence, [
            'preview' => 'Preview (dry-run — never touches the tree)',
            'apply' => 'Apply on its own branch',
            'skip' => 'Skip for now',
        ], 'preview');

        match ($action) {
            'preview' => $this->previewStep($step),
            'apply' => $this->applyStep($step),
            default => null,
        };
    }

    private function previewStep(RepairStep $step): void
    {
        $outcome = $this->runner->fix($step, $this->audit()->findings, dryRun: true, noGit: true);
        $this->printOutcome($outcome, preview: true);
    }

    private function applyStep(RepairStep $step): void
    {
        if ($step->requiresApproval
            && ! $this->io->confirm("Step {$step->sequence} is {$step->risk->value} risk — apply it?", false)) {
            $this->output->writeln('<comment>Skipped.</comment>');

            return;
        }

        $outcome = $this->runner->fix($step, $this->audit()->findings);
        $this->sessionOutcomes[$step->id] = $outcome->result->status->value;
        $this->printOutcome($outcome);

        if ($outcome->result->status === FixStatus::Reverted) {
            $this->output->writeln('<error>Change reverted — inspect .refit/steps/ before continuing the queue.</error>');
        }
    }

    private function printOutcome(StepOutcome $outcome, bool $preview = false): void
    {
        $status = $outcome->result->status->value;
        $label = $preview ? 'preview' : 'result';
        $this->output->writeln(sprintf('  %s: <info>%s</info>%s', $label, $status, $outcome->branch ? ' on '.$outcome->branch : ''));

        foreach (array_slice($outcome->result->notes, 0, 4) as $note) {
            if (trim($note) !== '') {
                $this->output->writeln('  <fg=gray>'.mb_strimwidth(trim($note), 0, 110, '…').'</>');
            }
        }

        if ($outcome->verification !== null) {
            foreach ($outcome->verification->results as $check) {
                $mark = ! $check->available ? '-' : ($check->passed ? '✓' : '✗');
                $this->output->writeln(sprintf('  %s %s', $mark, $check->check));
            }
        }
    }

    // -------------------------------------------------------------- batch

    private function batchMenu(AuditResult $audit): void
    {
        $steps = collect($this->plan()->steps())
            ->filter(fn (RepairStep $s) => in_array($s->fixer, FixStage::BATCHABLE_FIXERS, true))
            ->groupBy('fixer');

        if ($steps->isEmpty()) {
            $this->output->writeln('<comment>No mechanical (batchable) steps in the plan.</comment>');

            return;
        }

        foreach ($steps as $fixer => $group) {
            $count = $group->count();
            $approval = $group->contains(fn (RepairStep $s) => $s->requiresApproval);

            if (! $this->io->confirm(sprintf('Apply %d %s steps on one shared branch?', $count, $fixer), false)) {
                continue;
            }

            foreach ($this->runner->fixBatch($group->values()->all(), (string) $fixer, $audit->findings) as $outcome) {
                $this->sessionOutcomes[$outcome->step->id] = $outcome->result->status->value;
                $this->printOutcome($outcome);
            }
        }

        $this->output->writeln('<fg=gray>Batches are ordinary branches — review and merge them like step PRs.</>');
    }

    // ------------------------------------------------------------- verify

    private function verifyMenu(): int
    {
        $save = $this->io->confirm('Save the results as the baseline for future fixes?', false);
        $this->output->writeln('<fg=gray>Running checks…</>');

        $result = $this->runner->verify(null, $save);

        foreach ($result->results as $check) {
            $state = ! $check->available ? '<fg=gray>n/a</>' : ($check->passed ? '<info>pass</info>' : '<error>FAIL</error>');
            $this->output->writeln(sprintf(
                '  %-16s %s %s',
                $check->check,
                $state,
                mb_strimwidth(trim(preg_replace('/\s+/', ' ', $check->output)), 0, 70, '…'),
            ));
        }

        if ($save) {
            $this->output->writeln('<info>Baseline saved to .refit/verification.json</info>');
        }

        return $result->passed() ? 0 : 1;
    }

    // ------------------------------------------------------------- report

    private function reportMenu(AuditResult $audit): void
    {
        $format = $this->io->select('Report format', [
            'markdown' => 'Markdown (client-ready)',
            'json' => 'JSON (machine-readable)',
            'sarif' => 'SARIF (GitHub code scanning)',
        ], 'markdown');

        $rendered = $this->runner->report($audit, $format, $this->plan());
        $ext = ['json' => 'json', 'markdown' => 'md', 'sarif' => 'sarif'][$format];
        $path = $this->runner->artifacts()->write('report.'.$ext, $rendered);

        $this->output->writeln('<info>Report written to '.$path.'</info>');
    }
}
