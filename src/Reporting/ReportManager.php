<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Planning\ValueObjects\RepairPlan;

final class ReportManager
{
    /** @var array<string, Reporter> */
    private array $reporters = [];

    /** @param  iterable<int, Reporter>  $reporters */
    public function __construct(iterable $reporters, private array $config = [])
    {
        foreach ($reporters as $reporter) {
            $this->reporters[$reporter->format()] = $reporter;
        }
    }

    public function render(AuditResult $result, string $format, ?RepairPlan $plan = null): string
    {
        $reporter = $this->reporters[$format]
            ?? throw new \InvalidArgumentException("Unknown report format '{$format}'.");

        return $reporter->render($result, $plan);
    }

    /** @return array<int, string> */
    public function formats(): array
    {
        return array_keys($this->reporters);
    }
}
