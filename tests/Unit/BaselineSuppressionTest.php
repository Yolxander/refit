<?php

use Refit\Refit;

function baseline_app(): string
{
    $app = sys_get_temp_dir().'/refit-base-'.bin2hex(random_bytes(4));
    exec('cp -R '.escapeshellarg(fixture_path('sloppy-app')).' '.escapeshellarg($app));

    return $app;
}

function write_baseline(string $app, array $keys): void
{
    @mkdir($app.'/.refit', 0755, true);
    file_put_contents($app.'/.refit/baseline.json', json_encode(['finding_keys' => $keys]));
}

it('suppresses baselined findings and reports the count', function () {
    $app = baseline_app();
    $runner = Refit::runner($app, refit_config());

    $full = $runner->audit();
    expect($full->suppressedCount)->toBe(0);
    $total = $full->total();
    expect($total)->toBeGreaterThan(3);

    // accept everything
    write_baseline($app, $full->findings->map->baselineKey()->values()->all());

    $filtered = Refit::runner($app, refit_config())->audit();
    expect($filtered->total())->toBe(0)
        ->and($filtered->suppressedCount)->toBe($total);

    exec('rm -rf '.escapeshellarg($app));
});

it('only new findings surface after baselining', function () {
    $app = baseline_app();
    $full = Refit::runner($app, refit_config())->audit();

    // accept all but keep one key back
    $keys = $full->findings->map->baselineKey()->values()->all();
    $keptOut = array_pop($keys);
    write_baseline($app, $keys);

    $filtered = Refit::runner($app, refit_config())->audit();
    expect($filtered->total())->toBe(1)
        ->and($filtered->suppressedCount)->toBe(count($keys));

    exec('rm -rf '.escapeshellarg($app));
});

it('baseline keys survive line shifts', function () {
    $app = baseline_app();
    $full = Refit::runner($app, refit_config())->audit();
    write_baseline($app, $full->findings->map->baselineKey()->values()->all());

    // shift every line in the model down by inserting a comment block
    $model = $app.'/app/Models/Post.php';
    file_put_contents($model, "<?php\n// padding\n// padding\n// padding\n".substr(file_get_contents($model), 5));

    $filtered = Refit::runner($app, refit_config())->audit();
    expect($filtered->total())->toBe(0);

    exec('rm -rf '.escapeshellarg($app));
});

it('baseline.enabled=false in config disables suppression', function () {
    $app = baseline_app();
    $full = Refit::runner($app, refit_config())->audit();
    write_baseline($app, $full->findings->map->baselineKey()->values()->all());

    $unfiltered = Refit::runner($app, refit_config(['baseline' => ['enabled' => false]]))->audit();
    expect($unfiltered->total())->toBe($full->total())
        ->and($unfiltered->suppressedCount)->toBe(0);

    exec('rm -rf '.escapeshellarg($app));
});
