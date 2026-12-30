<?php

namespace Refit\Execution;

use Refit\Planning\ValueObjects\RepairStep;

/**
 * Routes a repair step to the fixer that claims it. `supports()` is the
 * last-line sanity check before execution.
 */
final class FixerManager implements Fixer
{
    /** @param  iterable<int, Fixer>  $fixers */
    public function __construct(private iterable $fixers) {}

    public function key(): string
    {
        return 'manager';
    }

    public function supports(RepairStep $step): bool
    {
        return $this->resolve($step) !== null;
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        $fixer = $this->resolve($step);

        if ($fixer === null) {
            return new FixResult(
                status: FixStatus::Skipped,
                notes: ["No fixer registered for '{$step->fixer}'."],
            );
        }

        return $fixer->fix($step, $context);
    }

    public function resolve(RepairStep $step): ?Fixer
    {
        foreach ($this->fixers as $fixer) {
            if ($fixer->key() === $step->fixer && $fixer->supports($step)) {
                return $fixer;
            }
        }

        return null;
    }
}
