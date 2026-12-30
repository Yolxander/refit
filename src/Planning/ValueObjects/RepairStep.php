<?php

namespace Refit\Planning\ValueObjects;

use Refit\Domain\Risk;

final readonly class RepairStep
{
    public function __construct(
        public string $id,
        public int $sequence,
        public string $title,
        public string $rationale,
        public array $findingIds,
        public string $fixer,
        public Risk $risk,
        public bool $requiresApproval,
        public array $declaredFiles,
        public array $verifyWith,
        public array $guardrails = [],
    ) {}

    public function slug(): string
    {
        return 'step-'.$this->sequence.'-'.substr(
            strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $this->title)),
            0, 40,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'sequence' => $this->sequence,
            'title' => $this->title,
            'rationale' => $this->rationale,
            'finding_ids' => $this->findingIds,
            'fixer' => $this->fixer,
            'risk' => $this->risk->value,
            'requires_approval' => $this->requiresApproval,
            'declared_files' => $this->declaredFiles,
            'verify_with' => $this->verifyWith,
            'guardrails' => $this->guardrails,
        ];
    }
}
