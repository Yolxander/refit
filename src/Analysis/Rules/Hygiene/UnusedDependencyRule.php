<?php

namespace Refit\Analysis\Rules\Hygiene;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Production dependencies nothing imports. Heuristic-only: package
 * namespace guessed from the composer name, so findings are low
 * confidence and meant for human review.
 */
final class UnusedDependencyRule implements Analyzer
{
    private const ALLOWLIST = [
        'laravel/framework', 'laravel/tinker', 'laravel/sanctum', 'laravel/passport',
        'laravel/horizon', 'laravel/telescope', 'laravel/octane', 'laravel/scout',
        'livewire/livewire', 'inertiajs/inertia-laravel', 'intervention/image',
        'spatie/laravel-permission', 'laravel/ui', 'laravel/breeze', 'laravel/jetstream',
    ];

    public function key(): string
    {
        return 'hygiene.unused-dependency';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        // With nothing scanned there is no evidence either way — flagging
        // every dependency would be pure noise.
        if ($context->files->phpFiles() === []) {
            return collect();
        }

        $imports = $context->files->importIndex();
        $findings = collect();

        foreach ($context->inventory->packages as $package) {
            // Self-registering packages are in use by definition: nothing
            // needs to import them, and mechanical removal is not safe.
            if ($package->dev || $package->hasLaravelProvider || in_array($package->name, self::ALLOWLIST, true)) {
                continue;
            }

            $ns = $package->guessedNamespace();
            $imported = false;

            foreach ($imports as $import) {
                if (str_starts_with($import, $ns.'\\') || $import === $ns) {
                    $imported = true;
                    break;
                }
            }

            if (! $imported && ! $context->files->containsString($ns)) {
                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), 'composer.json', null, $package->name),
                    rule: $this->key(),
                    title: sprintf('Package %s appears unused', $package->name),
                    description: 'No file imports its guessed namespace ('.$ns.'). Verify service-provider or facade usage before removing.',
                    severity: Severity::Info,
                    category: Category::Hygiene,
                    confidence: Confidence::Low,
                    file: 'composer.json',
                    evidence: ['package' => $package->name, 'constraint' => $package->constraint],
                    metadata: ['fixer' => 'composer'],
                ));
            }
        }

        return $findings;
    }
}
