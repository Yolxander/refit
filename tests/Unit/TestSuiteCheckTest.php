<?php

use Refit\Support\ProcessRunner;
use Refit\Verification\Checks\TestSuiteCheck;
use Refit\Verification\VerificationContext;

function app_with_suite(string $output, int $exitCode): string
{
    $app = sys_get_temp_dir().'/refit-suite-'.bin2hex(random_bytes(4));
    mkdir($app, 0755, true);

    file_put_contents($app.'/artisan', <<<PHP
<?php
echo {$output};
exit({$exitCode});
PHP);
    chmod($app.'/artisan', 0755);

    return $app;
}

function suite_context(string $app, ?int $baselineFailures): VerificationContext
{
    $baseline = $baselineFailures !== null
        ? ['checks' => ['tests' => ['metrics' => ['failed_count' => $baselineFailures]]]]
        : null;

    return new VerificationContext($app, refit_config(), new ProcessRunner, $baseline);
}

it('passes when the suite is green', function () {
    $app = app_with_suite(var_export("OK (10 tests)\n", true), 0);

    $result = (new TestSuiteCheck)->run(suite_context($app, null));

    expect($result->passed)->toBeTrue();

    exec('rm -rf '.escapeshellarg($app));
});

it('fails when the suite is red with no baseline', function () {
    $app = app_with_suite(var_export("Tests: 10, Failed: 2\n", true), 1);

    $result = (new TestSuiteCheck)->run(suite_context($app, null));

    expect($result->passed)->toBeFalse()
        ->and($result->metrics['failed_count'])->toBe(2);

    exec('rm -rf '.escapeshellarg($app));
});

it('tolerates failures at the baseline level but not regressions', function () {
    $app = app_with_suite(var_export("Tests: 10, Failed: 2\n", true), 1);

    expect((new TestSuiteCheck)->run(suite_context($app, 2))->passed)->toBeTrue()
        ->and((new TestSuiteCheck)->run(suite_context($app, 3))->passed)->toBeTrue()
        ->and((new TestSuiteCheck)->run(suite_context($app, 1))->passed)->toBeFalse();

    exec('rm -rf '.escapeshellarg($app));
});

it('is unavailable when neither artisan nor vendor exist', function () {
    $app = sys_get_temp_dir().'/refit-nothing-'.bin2hex(random_bytes(4));
    mkdir($app, 0755, true);

    $result = (new TestSuiteCheck)->run(suite_context($app, null));

    expect($result->available)->toBeFalse();

    exec('rm -rf '.escapeshellarg($app));
});
