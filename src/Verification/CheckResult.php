<?php

namespace Refit\Verification;

final readonly class CheckResult
{
    public function __construct(
        public string $check,
        public bool $passed,
        public bool $blocking,
        public string $output = '',
        public float $duration = 0.0,
        public bool $available = true,
        public array $metrics = [],
    ) {}

    public function toArray(): array
    {
        return [
            'check' => $this->check,
            'passed' => $this->passed,
            'blocking' => $this->blocking,
            'available' => $this->available,
            'duration' => round($this->duration, 2),
            'metrics' => $this->metrics,
            'output' => mb_substr($this->output, 0, 4000),
        ];
    }
}
