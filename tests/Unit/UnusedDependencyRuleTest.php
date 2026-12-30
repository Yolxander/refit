<?php

use Refit\Refit;

it('does not flag packages that self-register a laravel provider', function () {
    $app = sys_get_temp_dir().'/refit-unuseddep-'.bin2hex(random_bytes(4));
    mkdir($app.'/app', 0755, true);
    mkdir($app.'/vendor/composer', 0755, true);
    file_put_contents($app.'/app/Thing.php', "<?php\nclass Thing {}\n");
    file_put_contents($app.'/composer.json', json_encode([
        'require' => ['refit/refit' => '@dev', 'acme/plainlib' => '^1.0'],
    ]));
    file_put_contents($app.'/vendor/composer/installed.json', json_encode([
        'packages' => [
            ['name' => 'refit/refit', 'extra' => ['laravel' => ['providers' => ['Refit\\RefitServiceProvider']]]],
            ['name' => 'acme/plainlib'],
        ],
    ]));

    $findings = Refit::runner($app, refit_config())->audit()->findings
        ->where('rule', 'hygiene.unused-dependency')
        ->pluck('evidence')
        ->pluck('package')
        ->all();

    expect($findings)->toBe(['acme/plainlib']);

    exec('rm -rf '.escapeshellarg($app));
});
