<?php

use Refit\Analysis\Adapters\LarastanAdapter;
use Refit\Analysis\Adapters\PintAdapter;
use Refit\Analysis\AnalysisContext;
use Refit\Discovery\AppInventory;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\PackageInfo;
use Refit\Support\ProcessRunner;

function adapter_context(string $appPath): AnalysisContext
{
    $files = new InventoryContext($appPath, refit_config(), new ProcessRunner);

    return new AnalysisContext(new AppInventory, $files, refit_config());
}

it('skips silently when the target has no pint or phpstan binary', function () {
    $context = adapter_context(fixture_path('sloppy-app'));

    expect((new PintAdapter)->analyze($context))->toBeEmpty()
        ->and((new LarastanAdapter)->analyze($context))->toBeEmpty();
});

it('guesses package namespaces including symfony components', function () {
    expect((new PackageInfo('laravel/sanctum', '^4', false))->guessedNamespace())
        ->toBe('Laravel\Sanctum')
        ->and((new PackageInfo('symfony/process', '^7', false))->guessedNamespace())
        ->toBe('Symfony\Component\Process')
        ->and((new PackageInfo('league/csv', '^9', false))->guessedNamespace())
        ->toBe('League\Csv');
});

it('emits pint drift findings per file when the binary reports dirty files', function () {
    $app = sys_get_temp_dir().'/refit-pint-'.bin2hex(random_bytes(4));
    mkdir($app.'/vendor/bin', 0755, true);
    mkdir($app.'/app', 0755, true);

    // fake pint binary reporting drift in JSON format
    file_put_contents($app.'/vendor/bin/pint', <<<'PHP'
<?php
echo json_encode(['tool' => 'pint', 'result' => 'fail', 'files' => [
    ['path' => 'app/Sloppy.php', 'fixers' => ['braces_position']],
]]);
exit(1);
PHP);

    $findings = (new PintAdapter)->analyze(adapter_context($app));

    expect($findings)->toHaveCount(1)
        ->and($findings->first()->file)->toBe('app/Sloppy.php')
        ->and($findings->first()->metadata['fixer'])->toBe('pint');

    exec('rm -rf '.escapeshellarg($app));
});

it('parses phpstan raw output into findings', function () {
    $app = sys_get_temp_dir().'/refit-stan-'.bin2hex(random_bytes(4));
    mkdir($app.'/vendor/bin', 0755, true);

    file_put_contents($app.'/vendor/bin/phpstan', <<<'PHP'
<?php
echo $argv[0] ? "{$GLOBALS['_SERVER']['argv'][0]}" : '';
echo "/tmp/x/app/Models/Post.php:14:Access to an undefined property App\\Models\\Post::\$tilte.\n";
echo "not a parseable line\n";
echo "/tmp/x/app/Http/Controllers/A.php:3:Undefined variable: \$reqest.\n";
exit(1);
PHP);

    // the adapter parses absolute paths; our fake emits /tmp/x paths
    $findings = (new LarastanAdapter)->analyze(adapter_context($app));

    expect($findings)->toHaveCount(2)
        ->and($findings->first()->line)->toBe(14)
        ->and($findings->first()->category->value)->toBe('reliability');

    exec('rm -rf '.escapeshellarg($app));
});
