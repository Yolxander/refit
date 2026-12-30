<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\MigrationInfo;
use Refit\Support\SourceFile;

final class MigrationCollector implements Collector
{
    // dropIfExists is excluded: it is the canonical, safe rollback operation
    private const DESTRUCTIVE = 'dropColumn|renameColumn|truncate|DB::statement|DB::unprepared|DB::delete\(|->drop\(|Schema::drop\(';

    public function key(): string
    {
        return 'migrations';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        foreach ($context->phpFilesIn('database/migrations') as $file) {
            $inventory->migrations[] = new MigrationInfo(
                file: $file->relativePath,
                hasDown: $file->contains('/function\s+down\s*\(/'),
                downIsEmpty: $this->downIsEmpty($file),
                destructiveOps: $this->destructiveOps($file),
            );
        }
    }

    private function downIsEmpty(SourceFile $file): bool
    {
        $m = $file->matchAll('/function\s+down\s*\([^)]*\)[^{]*\{(.*?)\n\s*\}/s');
        if ($m === []) {
            return false;
        }

        $body = preg_replace('#(//[^\n]*|/\*.*?\*/)#s', '', $m[0]['groups'][1]);

        return trim($body ?? '') === '';
    }

    /** @return array<int, string> */
    private function destructiveOps(SourceFile $file): array
    {
        $ops = [];
        foreach ($file->matchAll('/('.self::DESTRUCTIVE.')/') as $m) {
            $ops[] = $m['groups'][1];
        }

        return array_values(array_unique($ops));
    }
}
