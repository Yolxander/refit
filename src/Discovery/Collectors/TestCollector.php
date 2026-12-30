<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\TestInfo;
use Refit\Support\SourceFile;

final class TestCollector implements Collector
{
    public function key(): string
    {
        return 'tests';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        foreach ($context->phpFilesIn('tests') as $file) {
            $inventory->tests[] = new TestInfo(
                file: $file->relativePath,
                referencedClasses: $this->referencedClasses($file),
            );
        }
    }

    /**
     * Classes a test plausibly exercises: imported App\* classes plus
     * PascalCase names used in static calls or instantiation.
     *
     * @return array<int, string>
     */
    private function referencedClasses(SourceFile $file): array
    {
        $classes = [];

        foreach ($file->imports() as $import) {
            if (str_starts_with($import, 'App\\')) {
                $classes[] = basename(str_replace('\\', '/', $import));
            }
        }

        foreach ($file->matchAll('/\b([A-Z][A-Za-z0-9_]*)::/') as $m) {
            $classes[] = $m['groups'][1];
        }

        foreach ($file->matchAll('/\bnew\s+([A-Z][A-Za-z0-9_]*)\s*\(/') as $m) {
            $classes[] = $m['groups'][1];
        }

        return array_values(array_unique($classes));
    }
}
