<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Planning\ValueObjects\RepairPlan;

interface Reporter
{
    public function format(): string;

    public function render(AuditResult $result, ?RepairPlan $plan = null): string;
}
