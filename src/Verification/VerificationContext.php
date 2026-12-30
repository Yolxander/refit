<?php

namespace Refit\Verification;

use Refit\Support\ProcessRunner;

final class VerificationContext
{
    public function __construct(
        public readonly string $appPath,
        public readonly array $config,
        public readonly ProcessRunner $process = new ProcessRunner,
        public readonly ?array $baseline = null,
    ) {}

    public function abs(string $relative): string
    {
        return rtrim($this->appPath, '/').'/'.ltrim($relative, '/');
    }

    public function testCommand(): string
    {
        return $this->config['verify']['test_command'] ?? 'php artisan test';
    }
}
