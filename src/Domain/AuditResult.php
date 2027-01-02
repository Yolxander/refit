<?php

namespace Refit\Domain;

use Illuminate\Support\Collection;

final readonly class AuditResult
{
    /**
     * @param  Collection<int, Finding>  $findings
     */
    public function __construct(
        public string $appPath,
        public Collection $findings,
        public ?array $inventorySummary = null,
        public ?array $baseline = null,
        public ?string $generatedAt = null,
        public int $suppressedCount = 0,
    ) {}

    public function total(): int
    {
        return $this->findings->count();
    }

    public function filesAffected(): int
    {
        return $this->findings->pluck('file')->filter()->unique()->count();
    }

    /** @return Collection<int, Finding> */
    public function byCategory(Category $category): Collection
    {
        return $this->findings->where('category', $category)->values();
    }

    /** @return Collection<int, Finding> */
    public function byRule(string $rule): Collection
    {
        return $this->findings->where('rule', $rule)->values();
    }

    /** @return array<string, int> */
    public function severityCounts(): array
    {
        $counts = array_fill_keys(array_column(Severity::cases(), 'value'), 0);

        foreach ($this->findings as $finding) {
            $counts[$finding->severity->value]++;
        }

        return $counts;
    }

    public function toArray(): array
    {
        return [
            'app_path' => $this->appPath,
            'generated_at' => $this->generatedAt,
            'total_findings' => $this->total(),
            'files_affected' => $this->filesAffected(),
            'suppressed_count' => $this->suppressedCount,
            'severity_counts' => $this->severityCounts(),
            'inventory' => $this->inventorySummary,
            'baseline' => $this->baseline,
            'findings' => $this->findings->map->toArray()->values()->all(),
        ];
    }
}
