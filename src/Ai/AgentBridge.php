<?php

namespace Refit\Ai;

use Refit\Execution\FixContext;
use Refit\Execution\FixResult;
use Refit\Planning\ValueObjects\RepairStep;

interface AgentBridge
{
    public function repair(RepairStep $step, FixContext $context): FixResult;
}
