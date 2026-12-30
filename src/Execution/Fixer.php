<?php

namespace Refit\Execution;

use Refit\Planning\ValueObjects\RepairStep;

interface Fixer
{
    public function key(): string;

    public function supports(RepairStep $step): bool;

    public function fix(RepairStep $step, FixContext $context): FixResult;
}
