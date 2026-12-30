<?php

namespace Refit\Discovery;

use Refit\Discovery\ValueObjects\ControllerInfo;
use Refit\Discovery\ValueObjects\GitInfo;
use Refit\Discovery\ValueObjects\MigrationInfo;
use Refit\Discovery\ValueObjects\ModelInfo;
use Refit\Discovery\ValueObjects\PackageInfo;
use Refit\Discovery\ValueObjects\RouteInfo;
use Refit\Discovery\ValueObjects\TestInfo;
use Refit\Discovery\ValueObjects\ViewInfo;

/**
 * The collected picture of the application. Collectors populate this;
 * analyzers read it. Everything is plain data so the audit stage never
 * depends on the target app booting.
 */
final class AppInventory
{
    /** @var array<int, RouteInfo> */
    public array $routes = [];

    /** @var array<int, ControllerInfo> */
    public array $controllers = [];

    /** @var array<int, ModelInfo> */
    public array $models = [];

    /** @var array<string, string> model basename => policy file path */
    public array $policies = [];

    /** @var array<int, string> */
    public array $jobs = [];

    /** @var array<int, MigrationInfo> */
    public array $migrations = [];

    /** @var array<int, ViewInfo> */
    public array $views = [];

    /** @var array<int, TestInfo> */
    public array $tests = [];

    /** @var array<int, PackageInfo> */
    public array $packages = [];

    public ?GitInfo $git = null;

    public ?string $laravelVersion = null;

    public ?string $phpVersion = null;

    /** @var array<string, string> collector key => error message */
    public array $collectorErrors = [];

    public function hasTests(): bool
    {
        return $this->tests !== [];
    }

    public function controllerFor(string $fqcn): ?ControllerInfo
    {
        foreach ($this->controllers as $controller) {
            if ($controller->fqcn === $fqcn || $controller->basename() === $fqcn) {
                return $controller;
            }
        }

        return null;
    }

    public function modelFor(string $basename): ?ModelInfo
    {
        foreach ($this->models as $model) {
            if ($model->basename() === $basename) {
                return $model;
            }
        }

        return null;
    }

    public function hasPolicyFor(string $modelBasename): bool
    {
        return isset($this->policies[$modelBasename]);
    }

    /** @return array<int, string> all class basenames referenced by tests */
    public function testedClassNames(): array
    {
        $names = [];
        foreach ($this->tests as $test) {
            foreach ($test->referencedClasses as $class) {
                $names[] = $class;
            }
        }

        return array_values(array_unique($names));
    }

    public function summary(): array
    {
        return [
            'laravel_version' => $this->laravelVersion,
            'php_version' => $this->phpVersion,
            'routes' => count($this->routes),
            'controllers' => count($this->controllers),
            'models' => count($this->models),
            'policies' => count($this->policies),
            'jobs' => count($this->jobs),
            'migrations' => count($this->migrations),
            'views' => count($this->views),
            'tests' => count($this->tests),
            'packages' => count($this->packages),
            'git' => $this->git?->isRepo,
            'collector_errors' => $this->collectorErrors,
        ];
    }
}
