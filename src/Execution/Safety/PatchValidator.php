<?php

namespace Refit\Execution\Safety;

use Refit\Planning\ValueObjects\RepairStep;

/**
 * Validates a produced change before it is committed: touches only
 * declared files, stays under the size cap, avoids protected paths,
 * and introduces no secret-shaped strings.
 */
final class PatchValidator
{
    private const SECRET_PATTERNS = [
        '/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/',
        '/(?:api[_-]?key|api[_-]?secret|secret[_-]?key)\s*[:=]\s*[\'"][A-Za-z0-9_\-]{16,}/i',
        '/(?:password|passwd)\s*[:=]\s*[\'"][^\'"]{8,}/i',
        '/AKIA[0-9A-Z]{16}/',
        '/sk-(?:live|test)?-[A-Za-z0-9]{20,}/',
    ];

    /**
     * @param  array<int, string>  $changedFiles
     * @return array<int, string> violations
     */
    public function validate(array $changedFiles, ?string $diff, RepairStep $step, array $config): array
    {
        $violations = [];
        $protected = $config['safety']['protected_paths'] ?? [];
        $max = (int) ($config['safety']['max_files_per_step'] ?? 15);
        $declared = $step->declaredFiles;

        if (count($changedFiles) > $max) {
            $violations[] = sprintf('Change touches %d files, over the limit of %d.', count($changedFiles), $max);
        }

        foreach ($changedFiles as $file) {
            foreach ($protected as $path) {
                if (str_starts_with($file, rtrim($path, '/').'/') || $file === rtrim($path, '/')) {
                    $violations[] = "Change touches protected path: {$file}";
                }
            }

            if ($declared !== [] && ! in_array($file, $declared, true)) {
                $violations[] = "Change touches undeclared file: {$file}";
            }
        }

        if ($diff !== null) {
            foreach (self::SECRET_PATTERNS as $pattern) {
                if (preg_match($pattern, $diff)) {
                    $violations[] = 'Diff contains a secret-shaped string.';
                    break;
                }
            }
        }

        return $violations;
    }
}
