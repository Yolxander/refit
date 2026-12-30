<?php

namespace Refit\Analysis\Rules\Reliability;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Synchronous mail, notification, and HTTP calls inside controllers —
 * work that belongs on the queue and will stall request latency.
 */
final class SyncSideEffectRule implements Analyzer
{
    public function key(): string
    {
        return 'reliability.sync-side-effects';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->files->phpFilesIn('app/Http') as $file) {
            foreach ($file->matchAll('/(Mail::to\(|Mail::send\(|Notification::send\(|->notify\(|Http::(?:withHeaders|withToken|timeout|acceptJson)?\s*\(?->?(?:get|post|put|patch|delete)\s*\()/') as $m) {
                $line = explode("\n", $file->contents)[$m['line'] - 1] ?? '';
                if (str_contains($line, 'dispatch') || str_contains($line, 'queue')) {
                    continue;
                }

                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $file->relativePath, $m['line']),
                    rule: $this->key(),
                    title: 'Synchronous external call in request cycle',
                    description: sprintf('Line %d: "%s" blocks the request; move it to a queued job.', $m['line'], trim($line)),
                    severity: Severity::Medium,
                    category: Category::Reliability,
                    confidence: Confidence::Medium,
                    file: $file->relativePath,
                    line: $m['line'],
                    evidence: ['code' => trim($line)],
                    metadata: ['fixer' => 'agent'],
                ));
            }
        }

        return $findings;
    }
}
