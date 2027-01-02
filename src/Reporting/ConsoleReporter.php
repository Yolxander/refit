<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Domain\Finding;
use Refit\Planning\ValueObjects\RepairPlan;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Compact console output: counts and groups first, the worst findings
 * capped to a short list, and a pointer to the full machine-readable
 * export. Interactive drill-down lives in the `refit` wizard; these
 * tables are the quick-glance version.
 */
final class ConsoleReporter implements Reporter
{
    private const TOP_FINDINGS = 8;

    private const SEVERITY_ORDER = ['critical', 'high', 'medium', 'low', 'info'];

    public function format(): string
    {
        return 'console';
    }

    public function render(AuditResult $result, ?RepairPlan $plan = null): string
    {
        $out = new BufferedOutput;

        $out->writeln('');
        $out->writeln(sprintf(
            '<info>Refit audit</info> — %d findings in %d files%s%s',
            $result->total(),
            $result->filesAffected(),
            $result->inventorySummary ? " ({$result->inventorySummary['routes']} routes, {$result->inventorySummary['controllers']} controllers, {$result->inventorySummary['models']} models)" : '',
            ($s = $this->severitySummary($result)) !== '' ? " — {$s}" : '',
        ));
        if ($result->suppressedCount > 0) {
            $out->writeln("<fg=gray>{$result->suppressedCount} findings accepted in the baseline — use --no-baseline to include them</>");
        }
        $out->writeln('');

        if ($result->total() === 0) {
            $out->writeln('<info>No findings — the application looks clean.</info>');

            return $out->fetch();
        }

        // When a plan is present (refit:plan), the audit detail is noise —
        // the plan itself is what the user asked for.
        if ($plan === null) {
            $this->renderGroups($out, $result);
            $this->renderTopFindings($out, $result);
        }

        if ($plan !== null && $plan->count() > 0) {
            $out->writeln("<info>Repair plan</info> — {$plan->count()} steps");
            $pt = new Table($out);
            $pt->setHeaders(['#', 'Fixer', 'Risk', 'Step']);
            foreach ($plan->steps() as $step) {
                $pt->addRow([$step->sequence, $step->fixer, $step->risk->value, mb_strimwidth($step->title, 0, 70, '…')]);
            }
            $pt->render();
        }

        return $out->fetch();
    }

    private function severitySummary(AuditResult $result): string
    {
        $parts = [];
        foreach (self::SEVERITY_ORDER as $sev) {
            $count = $result->severityCounts()[$sev] ?? 0;
            if ($count > 0) {
                $parts[] = "{$count} {$sev}";
            }
        }

        return implode(' · ', $parts);
    }

    private function renderGroups(BufferedOutput $out, AuditResult $result): void
    {
        $groups = [];
        foreach ($result->findings as $finding) {
            /** @var Finding $finding */
            $groups[$finding->rule]['count'] = ($groups[$finding->rule]['count'] ?? 0) + 1;
            $worst = $groups[$finding->rule]['severity'] ?? 'info';
            if (array_search($finding->severity->value, self::SEVERITY_ORDER) < array_search($worst, self::SEVERITY_ORDER)) {
                $groups[$finding->rule]['severity'] = $finding->severity->value;
            } else {
                $groups[$finding->rule]['severity'] = $worst;
            }
        }

        uasort($groups, fn ($a, $b) => array_search($a['severity'], self::SEVERITY_ORDER) <=> array_search($b['severity'], self::SEVERITY_ORDER)
            ?: $b['count'] <=> $a['count']);

        $table = new Table($out);
        $table->setHeaders(['Rule', 'Count', 'Severity']);
        foreach ($groups as $rule => $group) {
            $table->addRow([$rule, $group['count'], $group['severity']]);
        }
        $table->render();
        $out->writeln('');
    }

    private function renderTopFindings(BufferedOutput $out, AuditResult $result): void
    {
        $rank = array_flip(self::SEVERITY_ORDER);
        $sorted = $result->findings->sortBy(fn (Finding $f) => $rank[$f->severity->value] ?? 99)->values();

        $table = new Table($out);
        $table->setHeaders(['Severity', 'Finding', 'Location']);

        foreach ($sorted->take(self::TOP_FINDINGS) as $finding) {
            $table->addRow([
                $finding->severity->value,
                mb_strimwidth($finding->title, 0, 60, '…'),
                ($finding->file ?? '-').($finding->line ? ":{$finding->line}" : ''),
            ]);
        }
        $table->render();

        $remaining = $result->total() - self::TOP_FINDINGS;
        if ($remaining > 0) {
            $out->writeln("<comment>… {$remaining} more findings.</comment> Inspect them in the <info>refit</info> wizard, or export with --format=json / refit:report.");
        }
        $out->writeln('');
    }
}
