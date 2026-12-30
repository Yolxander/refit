<?php

namespace Refit\Analysis\Rules\Security;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Raw SQL entry points. Escalates to critical when the same line
 * interpolates variables or request input into the query string.
 */
final class RawSqlRule implements Analyzer
{
    private const RAW = '(?:DB::(?:raw|statement|select|insert|update|delete|unprepared)|->(?:whereRaw|selectRaw|orderByRaw|havingRaw|fromRaw|statement))\s*\(';

    public function key(): string
    {
        return 'security.raw-sql';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->files->phpFiles() as $file) {
            if (str_starts_with($file->relativePath, 'tests/')) {
                continue;
            }

            foreach ($file->matchAll('/'.self::RAW.'/') as $m) {
                $line = $this->lineContents($file->contents, $m['line']);
                $interpolated = (bool) preg_match('/"[^"]*\{\$|"[^"]*\$[a-zA-Z_]|\.\s*\$|\$request->/', $line);

                $findings->push(new Finding(
                    id: Finding::makeId($this->key(), $file->relativePath, $m['line']),
                    rule: $this->key(),
                    title: $interpolated ? 'Raw SQL with interpolated input' : 'Raw SQL usage',
                    description: $interpolated
                        ? sprintf('Line %d interpolates variables into raw SQL — likely SQL injection.', $m['line'])
                        : sprintf('Line %d uses raw SQL; verify all values are bound parameters.', $m['line']),
                    severity: $interpolated ? Severity::Critical : Severity::Medium,
                    category: Category::Security,
                    confidence: $interpolated ? Confidence::High : Confidence::Medium,
                    file: $file->relativePath,
                    line: $m['line'],
                    evidence: ['code' => trim($line)],
                    metadata: ['fixer' => 'agent'],
                ));
            }
        }

        return $findings;
    }

    private function lineContents(string $contents, int $line): string
    {
        return explode("\n", $contents)[$line - 1] ?? '';
    }
}
