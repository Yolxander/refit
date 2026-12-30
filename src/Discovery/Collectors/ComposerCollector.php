<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\PackageInfo;

final class ComposerCollector implements Collector
{
    private const SKIP = ['php', 'composer-runtime-api', 'php-64bit', 'hhvm'];

    public function key(): string
    {
        return 'composer';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        $composerFile = $context->abs('composer.json');
        if (! is_file($composerFile)) {
            return;
        }

        $composer = json_decode((string) file_get_contents($composerFile), true);
        if (! is_array($composer)) {
            return;
        }

        foreach (['require' => false, 'require-dev' => true] as $section => $dev) {
            foreach ($composer[$section] ?? [] as $name => $constraint) {
                if (in_array($name, self::SKIP, true) || str_starts_with($name, 'ext-') || str_starts_with($name, 'lib-')) {
                    if ($name === 'laravel/framework') {
                        $inventory->laravelVersion = (string) $constraint;
                    }

                    continue;
                }

                if ($name === 'laravel/framework') {
                    $inventory->laravelVersion = (string) $constraint;
                }

                $inventory->packages[] = new PackageInfo(
                    name: $name,
                    constraint: (string) $constraint,
                    dev: $dev,
                );
            }
        }
    }
}
