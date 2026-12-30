<?php

namespace Refit\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Refit\RefitServiceProvider;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [RefitServiceProvider::class];
    }
}
