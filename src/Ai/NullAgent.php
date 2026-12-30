<?php

namespace Refit\Ai;

use Refit\Execution\FixContext;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

final class NullAgent implements AgentBridge
{
    public function repair(RepairStep $step, FixContext $context): FixResult
    {
        return new FixResult(FixStatus::Skipped, notes: ['No agent driver configured.']);
    }
}
