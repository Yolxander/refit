<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\ControllerInfo;

final class ControllerCollector implements Collector
{
    public function key(): string
    {
        return 'controllers';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        foreach ($context->phpFilesIn('app/Http/Controllers') as $file) {
            $fqcn = $file->fqcn();
            if ($fqcn === null) {
                continue;
            }

            $inventory->controllers[] = new ControllerInfo(
                fqcn: $fqcn,
                file: $file->relativePath,
                publicMethods: $file->publicMethods(),
                loc: $file->loc(),
                hasAuthorizationSignals: $file->contains(
                    '/(authorize(?:Resource)?\(|Gate::|->middleware\(\s*[\'"]can[:}]|can:|loadAndAuthorize|Policy::class)/'
                ),
                referencedModels: $this->referencedModels($file),
            );
        }
    }

    /** @return array<int, string> */
    private function referencedModels($file): array
    {
        $models = [];

        foreach ($file->imports() as $import) {
            if (str_starts_with($import, 'App\\Models\\') || str_starts_with($import, 'App\\')) {
                $base = basename(str_replace('\\', '/', $import));
                if (preg_match('/^[A-Z]/', $base) && ! str_ends_with($base, 'Controller')) {
                    $models[] = $base;
                }
            }
        }

        return array_values(array_unique($models));
    }
}
