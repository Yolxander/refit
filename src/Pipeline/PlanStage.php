<?php

namespace Refit\Pipeline;

use Refit\Domain\AuditResult;
use Refit\Planning\Planner;
use Refit\Planning\ValueObjects\RepairPlan;
use Refit\Support\ArtifactStore;

final class PlanStage
{
    public function __construct(private Planner $planner) {}

    public function run(AuditResult $audit, array $config, ?ArtifactStore $artifacts = null): RepairPlan
    {
        $plan = $this->planner->plan($audit, $config);

        $artifacts?->write('plan.json', json_encode($plan->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $plan;
    }
}
