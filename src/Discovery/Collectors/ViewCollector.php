<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\ViewInfo;

final class ViewCollector implements Collector
{
    public function key(): string
    {
        return 'views';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        foreach ($context->bladeFiles() as $file) {
            $inventory->views[] = new ViewInfo(
                file: $file->relativePath,
                loc: $file->loc(),
                hasDbCalls: $file->contains('/(DB::|\b[A-Z][A-Za-z0-9_]*::(?:all|find|findOrFail|where|first|get|paginate)\s*\()/'),
                hasSideEffects: $file->contains('/(->save\s*\(|::create\s*\(|->update\s*\(|->delete\s*\(|Mail::|Http::|Notification::)/'),
            );
        }
    }
}
