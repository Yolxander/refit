<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;

final class JobCollector implements Collector
{
    public function key(): string
    {
        return 'jobs';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        foreach (['app/Jobs', 'app/Listeners', 'app/Console/Commands', 'app/Notifications'] as $dir) {
            foreach ($context->phpFilesIn($dir) as $file) {
                $fqcn = $file->fqcn();
                if ($fqcn !== null) {
                    $inventory->jobs[] = $fqcn;
                }
            }
        }
    }
}
