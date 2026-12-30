<?php

namespace Refit\Execution;

use Illuminate\Support\Collection;
use Refit\Ai\AgentBridge;
use Refit\Support\ProcessRunner;

final class FixContext
{
    public function __construct(
        public readonly string $appPath,
        public readonly array $config,
        public readonly bool $dryRun = false,
        public readonly ProcessRunner $process = new ProcessRunner,
        public readonly Collection $findings = new Collection,
        public readonly ?AgentBridge $agent = null,
    ) {}

    public function abs(string $relative): string
    {
        return rtrim($this->appPath, '/').'/'.ltrim($relative, '/');
    }

    public function agentEnabled(): bool
    {
        return (bool) ($this->config['agent']['enabled'] ?? false);
    }
}
