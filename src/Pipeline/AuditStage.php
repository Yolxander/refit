<?php

namespace Refit\Pipeline;

use Refit\Analysis\AnalysisContext;
use Refit\Analysis\RuleRegistry;
use Refit\Discovery\InventoryBuilder;
use Refit\Discovery\InventoryContext;
use Refit\Domain\AuditResult;
use Refit\Domain\Finding;
use Refit\Domain\Severity;
use Refit\Support\ArtifactStore;
use Refit\Support\ProcessRunner;

final class AuditStage
{
    public function __construct(
        private InventoryBuilder $inventoryBuilder,
        private RuleRegistry $rules,
    ) {}

    public function run(string $appPath, array $config, ?ArtifactStore $artifacts = null): AuditResult
    {
        $files = new InventoryContext($appPath, $config, new ProcessRunner);
        $inventory = $this->inventoryBuilder->build($files);
        $context = new AnalysisContext($inventory, $files, $config);

        $findings = $this->rules->run($context)->map(
            fn (Finding $f) => $this->applySeverityOverride($f, $config),
        );

        // Baseline suppression: findings the team already accepted are
        // filtered out of the active list (PHPStan-style). Line-agnostic
        // keys survive edits that shift positions.
        $suppressed = 0;
        if (($config['baseline']['enabled'] ?? true) && $artifacts !== null) {
            $baselineKeys = $artifacts->readJson('baseline.json')['finding_keys'] ?? [];
            if ($baselineKeys !== []) {
                $baselineKeys = array_flip($baselineKeys);
                $active = $findings->reject(function (Finding $f) use ($baselineKeys, &$suppressed) {
                    if (isset($baselineKeys[$f->baselineKey()])) {
                        $suppressed++;

                        return true;
                    }

                    return false;
                });
                $findings = $active;
            }
        }

        $result = new AuditResult(
            appPath: $appPath,
            findings: $findings->values(),
            inventorySummary: $inventory->summary(),
            baseline: $artifacts?->readJson('verification.json'),
            generatedAt: date('c'),
            suppressedCount: $suppressed,
        );

        $artifacts?->write('audit.json', json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $result;
    }

    private function applySeverityOverride(Finding $finding, array $config): Finding
    {
        $override = $config['rules']['severity_overrides'][$finding->rule] ?? null;

        return $override !== null
            ? $finding->withSeverity(Severity::fromString($override))
            : $finding;
    }
}
