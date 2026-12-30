<?php

namespace Refit\Planning\ValueObjects;

final class RepairPlan
{
    /** @var array<int, RepairStep> */
    private array $steps = [];

    public function add(RepairStep $step): void
    {
        $this->steps[] = $step;
    }

    /** @return array<int, RepairStep> */
    public function steps(): array
    {
        return $this->steps;
    }

    public function count(): int
    {
        return count($this->steps);
    }

    public function step(string $id): ?RepairStep
    {
        foreach ($this->steps as $step) {
            if ($step->id === $id || (string) $step->sequence === $id) {
                return $step;
            }
        }

        return null;
    }

    public function toArray(): array
    {
        return [
            'total_steps' => $this->count(),
            'steps' => array_map(fn (RepairStep $s) => $s->toArray(), $this->steps),
        ];
    }
}
