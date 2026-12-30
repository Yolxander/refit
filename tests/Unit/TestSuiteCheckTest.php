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

it('parses phpunit machine-readable json output for failure counts', function () {
    $check = new TestSuiteCheck;
    $method = new ReflectionMethod($check, 'failureCount');
    $method->setAccessible(true);

    $json = '{"tool":"phpunit","result":"failed","tests":5,"passed":3,"assertions":9,"failed":2}';
    expect($method->invoke($check, $json))->toBe(2);
    expect($method->invoke($check, '{"tool":"phpunit","result":"passed","tests":2,"passed":2,"failed":0}'))->toBe(0);
    expect($method->invoke($check, "noise\n".$json."\ntrailing"))->toBe(2);
});

it('scrubs env vars declared in phpunit.xml from the test subprocess', function () {
    $check = new TestSuiteCheck;
    $method = new ReflectionMethod($check, 'phpunitEnvScrub');
    $method->setAccessible(true);

    $app = sys_get_temp_dir().'/refit-scrub-'.bin2hex(random_bytes(4));
    mkdir($app, 0755, true);
    file_put_contents($app.'/phpunit.xml', <<<'XML'
<?xml version="1.0"?>
<phpunit>
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="SESSION_DRIVER" value="array"/>
        <server name="OTHER" value="x"/>
    </php>
</phpunit>
XML);

    $scrub = $method->invoke($check, $app);
    expect($scrub)->toBe(['APP_ENV' => false, 'SESSION_DRIVER' => false]);

    // falls back to phpunit.xml.dist
    rename($app.'/phpunit.xml', $app.'/phpunit.xml.dist');
    expect($method->invoke($check, $app))->toBe(['APP_ENV' => false, 'SESSION_DRIVER' => false]);

    // no file at all → nothing to scrub
    unlink($app.'/phpunit.xml.dist');
    expect($method->invoke($check, $app))->toBe([]);

    exec('rm -rf '.escapeshellarg($app));
});
