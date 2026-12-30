<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

final class ComposerRemoveFixer implements Fixer
{
    public function key(): string
    {
        return 'composer';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        $packages = [];
        foreach ($context->findings as $finding) {
            if (in_array($finding->id, $step->findingIds, true)) {
                $packages[] = $finding->evidence['package'] ?? null;
            }
        }
        $packages = array_filter($packages);

        if ($packages === []) {
            return new FixResult(FixStatus::Skipped, notes: ['No packages resolved from findings.']);
        }

        if ($context->dryRun) {
            return new FixResult(
                status: FixStatus::DryRun,
                filesChanged: ['composer.json', 'composer.lock'],
                notes: ['Would run: composer remove '.implode(' ', $packages)],
            );
        }

        $result = $context->process->run(
            array_merge(['composer', 'remove', '--no-interaction'], $packages),
            $context->appPath,
        );

        return new FixResult(
            status: $result->successful() ? FixStatus::Applied : FixStatus::Failed,
            filesChanged: $result->successful() ? ['composer.json', 'composer.lock'] : [],
            notes: [trim($result->output.$result->errorOutput)],
        );
    }
}
