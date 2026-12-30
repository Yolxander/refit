<?php

namespace Refit\Ai;

use Refit\Domain\Finding;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Builds the constrained prompt for a judgment repair: one step, the
 * findings it resolves, the files it may touch, and the guardrails.
 */
final class PromptBuilder
{
    /** @param  iterable<int, Finding>  $findings */
    public function build(RepairStep $step, iterable $findings, array $fileContents): string
    {
        $prompt = "You are repairing one issue in a Laravel application. Stay strictly within scope.\n\n";
        $prompt .= "## Task\n{$step->title}\n\n{$step->rationale}\n\n";

        $prompt .= "## Findings\n";
        foreach ($findings as $finding) {
            $prompt .= "- [{$finding->severity->value}] {$finding->title} ({$finding->file}".($finding->line ? ":{$finding->line}" : '').")\n";
        }

        $prompt .= "\n## Guardrails\n";
        $prompt .= "- Modify ONLY these files: ".implode(', ', $step->declaredFiles)."\n";
        $prompt .= "- Preserve external behavior; add or update tests if the change alters logic.\n";
        foreach ($step->guardrails as $g) {
            $prompt .= "- {$g}\n";
        }

        $prompt .= "\n## Files\n";
        foreach ($fileContents as $path => $contents) {
            $prompt .= "### {$path}\n```php\n{$contents}\n```\n\n";
        }

        return $prompt;
    }
}
