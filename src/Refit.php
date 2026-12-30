<?php

namespace Refit;

use Refit\Analysis\Adapters;
use Refit\Analysis\Analyzer;
use Refit\Analysis\Rules;
use Refit\Discovery\Collector;
use Refit\Discovery\Collectors;
use Refit\Execution\Fixer;
use Refit\Execution\Fixers;
use Refit\Pipeline\RescueRunner;
use Refit\Verification\Check;
use Refit\Verification\Checks;

/**
 * Composition root: builds the harness without requiring a container, so
 * the same wiring works inside artisan commands, tests, the MCP server,
 * and a plain PHP script.
 */
final class Refit
{
    /** @return array<int, class-string<Collector>> */
    public static function collectorClasses(): array
    {
        return [
            Collectors\RouteCollector::class,
            Collectors\ControllerCollector::class,
            Collectors\ModelCollector::class,
            Collectors\PolicyCollector::class,
            Collectors\MigrationCollector::class,
            Collectors\ViewCollector::class,
            Collectors\TestCollector::class,
            Collectors\ComposerCollector::class,
            Collectors\JobCollector::class,
            Collectors\GitCollector::class,
        ];
    }

    /** @return array<int, class-string<Analyzer>> */
    public static function ruleClasses(): array
    {
        return [
            Rules\Security\MissingPolicyRule::class,
            Rules\Security\MassAssignmentRule::class,
            Rules\Security\RawSqlRule::class,
            Rules\Database\NPlusOneRule::class,
            Rules\Database\UnsafeMigrationRule::class,
            Rules\Architecture\LogicInBladeRule::class,
            Rules\Architecture\FatControllerRule::class,
            Rules\Architecture\DuplicateCrudRule::class,
            Rules\Reliability\SyncSideEffectRule::class,
            Rules\Reliability\DebugLeftoverRule::class,
            Rules\Testing\MissingTestRule::class,
            Rules\Hygiene\DeadRouteRule::class,
            Rules\Hygiene\UnusedDependencyRule::class,
            Adapters\PintAdapter::class,
            Adapters\LarastanAdapter::class,
        ];
    }

    /** @return array<int, class-string<Check>> */
    public static function checkClasses(): array
    {
        return [
            Checks\TestSuiteCheck::class,
            Checks\LarastanCheck::class,
            Checks\PintCheck::class,
            Checks\ComposerAuditCheck::class,
            Checks\RouteCacheCheck::class,
            Checks\MigrationCheck::class,
        ];
    }

    /** @return array<int, class-string<Fixer>> */
    public static function fixerClasses(): array
    {
        return [
            Fixers\PintFixer::class,
            Fixers\RectorFixer::class,
            Fixers\ComposerRemoveFixer::class,
            Fixers\FillableGuardFixer::class,
            Fixers\PolicyGeneratorFixer::class,
            Fixers\AgentFixer::class,
            Fixers\ManualFixer::class,
        ];
    }

    /**
     * @param  array<int, Collector>|null  $collectors  extra/override collectors
     * @param  array<int, Analyzer>|null  $rules  extra/override rules
     * @param  array<int, Check>|null  $checks
     * @param  array<int, Fixer>|null  $fixers
     */
    public static function runner(
        string $appPath,
        ?array $config = null,
        ?array $collectors = null,
        ?array $rules = null,
        ?array $checks = null,
        ?array $fixers = null,
    ): RescueRunner {
        $config = array_replace_recursive(self::defaultConfig(), $config ?? []);

        return RescueRunner::make(
            appPath: $appPath,
            config: $config,
            collectors: $collectors ?? array_map(fn ($c) => new $c, self::collectorClasses()),
            rules: $rules ?? array_map(fn ($c) => new $c, self::ruleClasses()),
            checks: $checks ?? array_map(fn ($c) => new $c, self::checkClasses()),
            fixers: $fixers ?? array_map(fn ($c) => new $c, self::fixerClasses()),
        );
    }

    public static function defaultConfig(): array
    {
        return require dirname(__DIR__).'/config/refit.php';
    }
}
