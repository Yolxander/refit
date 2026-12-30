<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Judgment repairs delegated to an external agent through AgentBridge.
 * Same guardrails as every fixer: one step, declared files, verification.
 */
final class AgentFixer implements Fixer
{
    public function key(): string
    {
        return 'agent';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        if (! $context->agentEnabled() || $context->agent === null) {
            return new FixResult(
                status: FixStatus::Skipped,
                notes: ['Agent driver disabled. Enable refit.agent.enabled or fix manually.'],
            );
        }

        if (count($step->declaredFiles) > ($context->config['agent']['max_files_per_step'] ?? 8)) {
            return new FixResult(
                status: FixStatus::Skipped,
                notes: ['Step exceeds agent.max_files_per_step; split it manually.'],
            );
        }

        try {
            return $context->agent->repair($step, $context);
        } catch (\Throwable $e) {
            return new FixResult(FixStatus::Failed, notes: ['Agent error: '.$e->getMessage()]);
        }
    }
}
