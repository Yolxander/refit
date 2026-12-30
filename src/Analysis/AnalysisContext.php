<?php

namespace Refit\Analysis;

use Refit\Discovery\AppInventory;
use Refit\Discovery\InventoryContext;

final class AnalysisContext
{
    public function __construct(
        public readonly AppInventory $inventory,
        public readonly InventoryContext $files,
        public readonly array $config,
    ) {}

    public function appPath(): string
    {
        return $this->files->appPath;
    }

    public function threshold(string $key, int $default): int
    {
        return (int) ($this->config['thresholds'][$key] ?? $default);
    }
}
