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

    /**
     * Packages that self-register a Laravel service provider (composer
     * auto-discovery) are wired into the framework boot even when nothing
     * imports their namespace — installed.json is the ground truth.
     *
     * @return array<string, true>
     */
    private function laravelProviders(string $installedJson): array
    {
        if (! is_file($installedJson)) {
            return [];
        }

        $installed = json_decode((string) file_get_contents($installedJson), true);
        $packages = $installed['packages'] ?? [];
        $providers = [];

        foreach ($packages as $package) {
            if (! empty($package['extra']['laravel']['providers'] ?? null) && isset($package['name'])) {
                $providers[$package['name']] = true;
            }
        }

        return $providers;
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

        $providers = $this->laravelProviders($context->abs('vendor/composer/installed.json'));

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
                    hasLaravelProvider: isset($providers[$name]),
                );
            }
        }
    }
}
