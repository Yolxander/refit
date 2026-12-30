<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Planning\ValueObjects\RepairPlan;

final class JsonReporter implements Reporter
{
    public function format(): string
    {
        return 'json';
    }

    public function render(AuditResult $result, ?RepairPlan $plan = null): string
    {
        return json_encode(
            array_merge($result->toArray(), $plan ? ['plan' => $plan->toArray()] : []),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
        )."\n";
    }
}
