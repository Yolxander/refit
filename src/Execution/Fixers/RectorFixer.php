<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

final class RectorFixer implements Fixer
{
    public function key(): string
    {
        return 'rector';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        $binary = $context->abs('vendor/bin/rector');
        if (! is_file($binary)) {
            return new FixResult(FixStatus::Skipped, notes: ['vendor/bin/rector not installed.']);
        }

        $args = array_merge(['php', $binary, 'process'], $step->declaredFiles);
        if ($context->dryRun) {
            $args[] = '--dry-run';
        }

        $result = $context->process->run($args, $context->appPath);
        $changed = $result->output !== '' && ! str_contains($result->output, 'No changes');

        return new FixResult(
            status: $context->dryRun
                ? FixStatus::DryRun
                : ($result->successful() || $changed ? FixStatus::Applied : FixStatus::Failed),
            filesChanged: $step->declaredFiles,
            notes: [trim($result->output)],
        );
    }
}
