<?php

namespace Refit\Planning;

use Illuminate\Support\Collection;
use Refit\Domain\Finding;
use Refit\Domain\Risk;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Maps findings onto the fixer that can repair them and the blast radius
 * the repair is allowed to touch. One step per fixer+file: one logical
 * change, one branch, one diff.
 */
final class RepairStepFactory
{
    /** fixer key => [risk, requiresApproval] */
    private const FIXER_PROFILES = [
        'pint' => [Risk::Low, false],
        'rector' => [Risk::Low, false],
        'fillable-guard' => [Risk::Medium, true],
        'policy-generator' => [Risk::Medium, true],
        'composer' => [Risk::Medium, true],
        'agent' => [Risk::High, true],
        'manual' => [Risk::High, true],
    ];

    /**
     * @param  Collection<int, Finding>  $findings  already phase-ordered
     * @return array<int, RepairStep>
     */
    public function steps(Collection $findings, array $config): array
    {
        $groups = [];
        foreach ($findings as $finding) {
            $fixer = $finding->metadata['fixer'] ?? 'manual';
            // category in the key keeps e.g. a safety-net step and a security
            // step on the same file as separate, individually-verifiable PRs
            $groups[$fixer.'|'.$finding->category->value.'|'.($finding->file ?? 'plan')][] = $finding;
        }

        $steps = [];
        $sequence = 0;

        foreach ($groups as $group) {
            $sequence++;

            /** @var array<int, Finding> $group */
            $first = $group[0];
            $fixer = $first->metadata['fixer'] ?? 'manual';
            [$risk, $approval] = self::FIXER_PROFILES[$fixer] ?? [Risk::High, true];

            // Declared scope = finding locations plus any target files a
            // rule says its fixer will create or modify (e.g. a new policy).
            $declared = array_values(array_unique(array_filter(array_merge(
                array_map(fn (Finding $f) => $f->file, $group),
                ...array_map(fn (Finding $f) => $f->metadata['declared_files'] ?? [], $group),
            ))));

            $steps[] = new RepairStep(
                id: 'step-'.substr(sha1($fixer.implode(',', array_map(fn ($f) => $f->id, $group))), 0, 10),
                sequence: $sequence,
                title: $this->title($fixer, $first, count($group)),
                rationale: $first->description,
                findingIds: array_map(fn (Finding $f) => $f->id, $group),
                fixer: $fixer,
                risk: $risk,
                requiresApproval: $approval,
                declaredFiles: $declared,
                verifyWith: $this->verifyWith($first, $config),
                guardrails: $this->guardrails($fixer),
            );
        }

        return $steps;
    }

    private function title(string $fixer, Finding $first, int $count): string
    {
        $suffix = $count > 1 ? ' (+'.($count - 1).' more)' : '';
        $file = $first->file ? basename($first->file) : 'project';

        return match ($fixer) {
            'pint' => "Fix code style in {$file}{$suffix}",
            'rector' => "Apply automated refactorings to {$file}{$suffix}",
            'fillable-guard' => "Add mass-assignment guard to {$file}{$suffix}",
            'policy-generator' => "Generate missing policy for {$file}{$suffix}",
            'composer' => "Remove unused dependency{$suffix}",
            'manual' => "[manual] {$first->title}{$suffix}",
            default => "[agent] {$first->title}{$suffix}",
        };
    }

    /** @return array<int, string> */
    private function verifyWith(Finding $finding, array $config): array
    {
        $perCategory = $config['verify']['per_category'] ?? [];

        return $perCategory[$finding->category->value]
            ?? $config['verify']['checks']
            ?? ['tests'];
    }

    /** @return array<int, string> */
    private function guardrails(string $fixer): array
    {
        return match ($fixer) {
            'agent' => ['one-module-per-pr', 'tests-required', 'diff-review'],
            'manual' => ['human-review-required'],
            'fillable-guard', 'policy-generator' => ['diff-review'],
            default => [],
        };
    }
}
