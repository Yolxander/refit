<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;

final class PolicyCollector implements Collector
{
    public function key(): string
    {
        return 'policies';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        // Convention: app/Policies/PostPolicy.php protects App\Models\Post
        foreach ($context->phpFilesIn('app/Policies') as $file) {
            $class = $file->className();
            if ($class !== null && str_ends_with($class, 'Policy')) {
                $inventory->policies[substr($class, 0, -6)] = $file->relativePath;
            }
        }

        // Explicit registration: Post::class => PostPolicy::class or Gate::policy(...)
        foreach ($context->phpFiles() as $file) {
            if (! str_contains($file->relativePath, 'Providers') && ! str_contains($file->relativePath, 'ServiceProvider')) {
                continue;
            }

            foreach ($file->matchAll('/([A-Za-z_][A-Za-z0-9_]*)::class\s*=>\s*([A-Za-z_][A-Za-z0-9_]*)::class/') as $m) {
                if (str_ends_with($m['groups'][2], 'Policy')) {
                    $inventory->policies[$m['groups'][1]] = $m['groups'][2];
                }
            }

            foreach ($file->matchAll('/Gate::policy\(\s*([A-Za-z_][A-Za-z0-9_]*)::class\s*,\s*([A-Za-z_][A-Za-z0-9_]*)::class/') as $m) {
                $inventory->policies[$m['groups'][1]] = $m['groups'][2];
            }
        }
    }
}
