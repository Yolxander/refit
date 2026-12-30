<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

final class PintFixer implements Fixer
{
    public function key(): string
    {
        return 'pint';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        $binary = $context->abs('vendor/bin/pint');
        if (! is_file($binary)) {
            return new FixResult(FixStatus::Skipped, notes: ['vendor/bin/pint not installed.']);
        }

        $args = array_merge(['php', $binary], $step->declaredFiles);
        if ($context->dryRun) {
            $args[] = '--test';
        }

        $result = $context->process->run($args, $context->appPath);

        if ($context->dryRun) {
            return new FixResult(
                status: FixStatus::DryRun,
                filesChanged: $step->declaredFiles,
                notes: [$result->successful() ? 'Pint reports the files are clean.' : 'Pint would reformat these files.'],
            );
        }

        return new FixResult(
            status: $result->successful() ? FixStatus::Applied : FixStatus::Failed,
            filesChanged: $result->successful() ? $step->declaredFiles : [],
            notes: [trim($result->output.$result->errorOutput)],
        );
    }
}
