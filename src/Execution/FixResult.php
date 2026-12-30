<?php

namespace Refit\Execution;

final readonly class FixResult
{
    public function __construct(
        public FixStatus $status,
        public array $filesChanged = [],
        public ?string $diff = null,
        public ?string $branch = null,
        public array $notes = [],
    ) {}

    public function ok(): bool
    {
        return in_array($this->status, [FixStatus::Applied, FixStatus::DryRun, FixStatus::Skipped], true);
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'files_changed' => $this->filesChanged,
            'branch' => $this->branch,
            'notes' => $this->notes,
            'diff' => $this->diff,
        ];
    }
}
