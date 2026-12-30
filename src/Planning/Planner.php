<?php

namespace Refit\Planning;

use Refit\Domain\AuditResult;
use Refit\Domain\Category;
use Refit\Domain\Finding;
use Refit\Planning\ValueObjects\RepairPlan;

/**
 * Sequences findings into the rescue order: safety net first, then
 * security, data integrity, dead code, architecture, and finally
 * mechanical cleanup. The order is deliberate — each phase makes the
 * next one safer.
 */
final class Planner
{
    private const PHASE_ORDER = [
        Category::Testing->value => 0,       // establish the safety net
        Category::Security->value => 1,
        Category::Database->value => 2,
        Category::Hygiene->value => 3,       // dead code and scaffolding
        Category::Architecture->value => 4,
        Category::Reliability->value => 5,
        Category::Style->value => 6,
    ];

    public function __construct(
        private Prioritizer $prioritizer = new Prioritizer,
        private RepairStepFactory $factory = new RepairStepFactory,
    ) {}

    public function plan(AuditResult $audit, array $config): RepairPlan
    {
        $ordered = $audit->findings
            ->sortBy(fn (Finding $f) => self::PHASE_ORDER[$f->category->value] ?? 9)
            ->values();

        $ordered = collect($ordered)
            ->groupBy(fn (Finding $f) => self::PHASE_ORDER[$f->category->value] ?? 9)
            ->sortKeys()
            ->flatMap(fn ($phase) => $this->prioritizer->order($phase))
            ->values();

        $plan = new RepairPlan;
        foreach ($this->factory->steps($ordered, $config) as $step) {
            $plan->add($step);
        }

        return $plan;
    }
}
