<?php

namespace Refit\Console\Concerns;

use Refit\Pipeline\RescueRunner;
use Refit\Refit;

trait BuildsRunner
{
    private function runnerFor(?string $path, ?array $configOverride = null): RescueRunner
    {
        $appPath = $path !== null && $path !== '' ? $path : base_path();

        $collectors = $this->taggedInstances('refit.collectors');
        $rules = $this->taggedInstances('refit.rules');
        $checks = $this->taggedInstances('refit.checks');
        $fixers = $this->taggedInstances('refit.fixers');

        $config = $configOverride ?? config('refit', Refit::defaultConfig());

        return Refit::runner(
            $appPath,
            $config,
            $collectors ?: null,
            $rules ?: null,
            $checks ?: null,
            $fixers ?: null,
        );
    }

    /** @return array<int, object> */
    private function taggedInstances(string $tag): array
    {
        try {
            return iterator_to_array($this->laravel->tagged($tag));
        } catch (\Throwable) {
            return [];
        }
    }
}
