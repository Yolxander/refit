<?php

namespace Refit;

use Illuminate\Support\ServiceProvider;
use Refit\Console\Commands\AuditCommand;
use Refit\Console\Commands\FixCommand;
use Refit\Console\Commands\McpCommand;
use Refit\Console\Commands\PlanCommand;
use Refit\Console\Commands\RefitCommand;
use Refit\Console\Commands\ReportCommand;
use Refit\Console\Commands\VerifyCommand;

final class RefitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/refit.php', 'refit');

        /*
         * Tag the defaults so applications and packages can add their own
         * rules, collectors, checks, and fixers from a service provider:
         *   $this->app->tag([MyRule::class], 'refit.rules');
         */
        $this->app->tag(Refit::collectorClasses(), 'refit.collectors');
        $this->app->tag(Refit::ruleClasses(), 'refit.rules');
        $this->app->tag(Refit::checkClasses(), 'refit.checks');
        $this->app->tag(Refit::fixerClasses(), 'refit.fixers');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes(
            [__DIR__.'/../config/refit.php' => config_path('refit.php')],
            'refit-config',
        );

        $this->commands([
            RefitCommand::class,
            AuditCommand::class,
            PlanCommand::class,
            FixCommand::class,
            VerifyCommand::class,
            ReportCommand::class,
            McpCommand::class,
        ]);
    }
}
