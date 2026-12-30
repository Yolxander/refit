<?php

namespace Refit\Reporting;

use Refit\Domain\AuditResult;
use Refit\Domain\Finding;
use Refit\Domain\Severity;
use Refit\Planning\ValueObjects\RepairPlan;

/**
 * SARIF 2.1.0 output — feeds GitHub code scanning and any SARIF-aware
 * review UI.
 */
final class SarifReporter implements Reporter
{
    private const LEVELS = [
        'critical' => 'error',
        'high' => 'error',
        'medium' => 'warning',
        'low' => 'note',
        'info' => 'note',
    ];

    public function format(): string
    {
        return 'sarif';
    }

    public function render(AuditResult $result, ?RepairPlan $plan = null): string
    {
        $rules = [];
        $results = [];

        foreach ($result->findings as $finding) {
            /** @var Finding $finding */
            $rules[$finding->rule] ??= [
                'id' => $finding->rule,
                'name' => $finding->rule,
                'shortDescription' => ['text' => $finding->title],
                'properties' => ['category' => $finding->category->value],
            ];

            $result_ = [
                'ruleId' => $finding->rule,
                'level' => self::LEVELS[$finding->severity->value] ?? 'warning',
                'message' => ['text' => $finding->description],
            ];

            if ($finding->file !== null) {
                $result_['locations'] = [[
                    'physicalLocation' => [
                        'artifactLocation' => ['uri' => $finding->file],
                        'region' => ['startLine' => $finding->line ?? 1],
                    ],
                ]];
            }

            $results[] = $result_;
        }

        return json_encode([
            'version' => '2.1.0',
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'runs' => [[
                'tool' => ['driver' => ['name' => 'refit', 'version' => '0.1.0', 'rules' => array_values($rules)]],
                'results' => $results,
            ]],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }
}
