<?php

namespace Refit\Execution\Fixers;

use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Narrows mass-assignment exposure on a model. Never loosens: a fully
 * guarded default stays guarded, an empty $guarded becomes an explicit
 * $fillable derived from declared $casts.
 */
final class FillableGuardFixer implements Fixer
{
    private const NEVER_FILLABLE = ['id', 'password', 'remember_token', 'email_verified_at', 'created_at', 'updated_at', 'deleted_at'];

    public function key(): string
    {
        return 'fillable-guard';
    }

    public function supports(RepairStep $step): bool
    {
        return $step->fixer === $this->key();
    }

    public function fix(RepairStep $step, FixContext $context): FixResult
    {
        $changed = [];
        $notes = [];

        foreach ($step->declaredFiles as $relative) {
            $path = $context->abs($relative);
            $contents = is_file($path) ? file_get_contents($path) : false;
            if ($contents === false) {
                continue;
            }

            $fillable = $this->deriveFillable($contents);
            $list = implode(', ', array_map(fn ($c) => "'{$c}'", $fillable));

            if (preg_match('/protected\s+\$guarded\s*=\s*\[\s*\]\s*;/', $contents)) {
                $new = $fillable !== []
                    ? "protected \$fillable = [{$list}];"
                    : "protected \$guarded = ['id', 'created_at', 'updated_at'];";
                $contents = preg_replace('/protected\s+\$guarded\s*=\s*\[\s*\]\s*;/', $new, $contents);
                $notes[] = "{$relative}: replaced empty \$guarded with ".($fillable !== [] ? 'explicit $fillable from $casts' : 'narrowed $guarded');
            } else {
                $notes[] = "{$relative}: left as-is (default is fully guarded); verify intended columns";

                continue;
            }

            if (! $context->dryRun && $contents !== false) {
                file_put_contents($path, $contents);
            }

            $changed[] = $relative;
        }

        return new FixResult(
            status: $context->dryRun ? FixStatus::DryRun : ($changed !== [] ? FixStatus::Applied : FixStatus::Skipped),
            filesChanged: $changed,
            notes: array_merge($notes, ['Review the column list against the migration — $casts is a heuristic source.']),
        );
    }

    /** @return array<int, string> */
    private function deriveFillable(string $contents): array
    {
        // supports both property style ($casts = [...]) and the Laravel 11+
        // method style (protected function casts(): array { return [...] })
        if (! preg_match('/\$casts\s*=\s*\[([^\]]*)\]/s', $contents, $m)
            && ! preg_match('/function\s+casts\s*\([^)]*\)[^{]*\{.*?return\s*\[([^\]]*)\]/s', $contents, $m)) {
            return [];
        }

        preg_match_all('/[\'"]([^\'"]+)[\'"]\s*=>/', $m[1], $keys);

        return array_values(array_diff($keys[1] ?? [], self::NEVER_FILLABLE));
    }
}
