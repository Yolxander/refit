<?php

namespace Refit\Pipeline;

use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Verification\VerificationResult;

final readonly class StepOutcome
{
    public function __construct(
        public RepairStep $step,
        public FixResult $result,
        public array $violations,
        public ?VerificationResult $verification,
        public ?string $branch,
        public ?string $blockReason = null,
    ) {}

    public function applied(): bool
    {
        return $this->result->status === FixStatus::Applied;
    }

    public function toArray(): array
    {
        return [
            'step' => $this->step->toArray(),
            'result' => $this->result->toArray(),
            'violations' => $this->violations,
            'verification' => $this->verification?->toArray(),
            'branch' => $this->branch,
            'blocked' => $this->blockReason,
        ];
    }
}
