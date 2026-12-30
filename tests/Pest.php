<?php

use Refit\Refit;
use Refit\Tests\TestCase;

uses(TestCase::class)->in('Feature');

function fixture_path(string $name): string
{
    return dirname(__FILE__).'/Fixtures/Apps/'.$name;
}

function refit_config(array $overrides = []): array
{
    return array_replace_recursive(Refit::defaultConfig(), $overrides);
}
