<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Domain\Finding;
use Refit\Planning\ValueObjects\RepairPlan;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Helper\TableCell;
use Symfony\Component\Console\Helper\TableCellStyle;
use Symfony\Component\Console\Output\BufferedOutput;

final class ConsoleReporter implements Reporter
{
    public function format(): string
    {
        return 'console';
    }

    public function render(AuditResult $result, ?RepairPlan $plan = null): string
    {
        $out = new BufferedOutput;

        $out->writeln('');
        $out->writeln(sprintf(
            '<info>Refit audit</info> — %d findings in %d files%s',
            $result->total(),
            $result->filesAffected(),
            $result->inventorySummary ? " ({$result->inventorySummary['routes']} routes, {$result->inventorySummary['controllers']} controllers, {$result->inventorySummary['models']} models)" : '',
        ));
        $out->writeln('');

        $severityStyle = [
            'critical' => 'error',
            'high' => 'comment',
            'medium' => 'comment',
        ];

        $table = new Table($out);
        $table->setHeaders(['Severity', 'Rule', 'Finding', 'Location']);

        foreach ($result->findings as $finding) {
            /** @var Finding $finding */
            $sev = $finding->severity->value;
            $tag = $severityStyle[$sev] ?? 'info';
            $table->addRow([
                new TableCell($sev, ['style' => new TableCellStyle(['fg' => $tag === 'error' ? 'red' : ($sev === 'high' ? 'yellow' : 'default')])]),
                $finding->rule,
                mb_strimwidth($finding->title, 0, 60, '…'),
                ($finding->file ?? '-').($finding->line ? ":{$finding->line}" : ''),
            ]);
        }

        $table->render();

        if ($plan !== null && $plan->count() > 0) {
            $out->writeln('');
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
}
