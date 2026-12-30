<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Domain\Finding;
use Refit\Planning\ValueObjects\RepairPlan;

/**
 * The deliverable an agency sends to a client: severity table, grouped
 * findings, sequenced repair plan, and the verification baseline.
 */
final class MarkdownReporter implements Reporter
{
    public function __construct(private array $config = []) {}

    public function format(): string
    {
        return 'markdown';
    }

    public function render(AuditResult $result, ?RepairPlan $plan = null): string
    {
        $stub = file_get_contents(dirname(__DIR__, 2).'/resources/stubs/report.md.stub');

        $counts = $result->severityCounts();
        $severityTable = '';
        foreach ($counts as $severity => $count) {
            if ($count > 0) {
                $severityTable .= '| '.ucfirst($severity)." | {$count} |\n";
            }
        }

        return strtr($stub, [
            '{{ client }}' => $this->config['report']['client_name'] ?? '—',
            '{{ app_path }}' => $result->appPath,
            '{{ generated_at }}' => $result->generatedAt ?? date('c'),
            '{{ laravel_version }}' => $result->inventorySummary['laravel_version'] ?? 'unknown',
            '{{ php_version }}' => $result->inventorySummary['php_version'] ?? PHP_VERSION,
            '{{ severity_table }}' => rtrim($severityTable),
            '{{ total_findings }}' => (string) $result->total(),
            '{{ files_affected }}' => (string) $result->filesAffected(),
            '{{ findings }}' => $this->findingsSection($result),
            '{{ plan }}' => $this->planSection($plan),
            '{{ baseline }}' => $this->baselineSection($result),
        ]);
    }

    private function findingsSection(AuditResult $result): string
    {
        $out = '';
        $grouped = $result->findings->groupBy(fn (Finding $f) => $f->category->value);

        foreach ($grouped as $category => $findings) {
            $out .= '### '.ucfirst($category)."\n\n";
            foreach ($findings as $finding) {
                $location = $finding->file ? '`'.$finding->file.($finding->line ? ':'.$finding->line : '').'`' : '';
                $out .= sprintf(
                    "- **[%s]** `%s` — %s %s\n  %s\n",
                    strtoupper($finding->severity->value),
                    $finding->rule,
                    $finding->title,
                    $location,
                    $finding->description,
                );
            }
            $out .= "\n";
        }

        return rtrim($out);
    }

    private function planSection(?RepairPlan $plan): string
    {
        if ($plan === null || $plan->count() === 0) {
            return '_No repair plan generated._';
        }

        $out = '';
        foreach ($plan->steps() as $step) {
            $approval = $step->requiresApproval ? ' ⚠️ requires approval' : '';
            $out .= sprintf(
                "%d. **%s** — `%s` fixer, %s risk%s\n   %s\n",
                $step->sequence,
                $step->title,
                $step->fixer,
                $step->risk->value,
                $approval,
                $step->rationale,
            );
        }

        return rtrim($out);
    }

    private function baselineSection(AuditResult $result): string
    {
        if ($result->baseline === null) {
            return '_No baseline recorded. Run `refit:verify --save-baseline`._';
        }

        $out = '';
        foreach ($result->baseline['checks'] ?? [] as $check => $info) {
            $status = ($info['passed'] ?? false) ? '✅' : '❌';
            $out .= "- {$status} `{$check}`\n";
        }

        return rtrim($out) ?: '_No baseline recorded._';
    }
}
