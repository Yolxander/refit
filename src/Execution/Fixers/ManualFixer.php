<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Steps a human must do: unsafe migrations, config changes, anything in
 * protected paths. The harness records them so they are never lost.
 */
final class ManualFixer implements Fixer
{
    public function key(): string
    {
        return 'manual';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        return new FixResult(
            status: FixStatus::Skipped,
            notes: ['Requires human work: '.$step->rationale],
        );
    }
}
