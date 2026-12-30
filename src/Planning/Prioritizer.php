<?php

namespace Refit\Planning;

use Refit\Domain\Category;
use Refit\Domain\Finding;

/**
 * Orders findings within a phase by real-world blast radius:
 * severity × confidence, boosted for public mutating routes and
 * anything touching security or data.
 */
final class Prioritizer
{
    public function score(Finding $finding): float
    {
        $score = $finding->severity->weight() * $finding->confidence->factor();

        if ($finding->category === Category::Security) {
            $score += 30;
        }

        if ($finding->category === Category::Database) {
            $score += 15;
        }

        $methods = $finding->evidence['methods'] ?? [];
        if (array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE']) !== []) {
            $score += 20;
        }

        if (($finding->evidence['unprotected_models'] ?? []) !== []) {
            $score += 10;
        }

        return $score;
    }

    /**
     * @param  iterable<int, Finding>  $findings
     * @return array<int, Finding>
     */
    public function order(iterable $findings): array
    {
        $ordered = [];
        foreach ($findings as $finding) {
            $ordered[] = $finding;
        }

        usort($ordered, fn (Finding $a, Finding $b) => $this->score($b) <=> $this->score($a));

        return $ordered;
    }
}
