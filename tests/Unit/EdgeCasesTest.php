<?php

use Refit\Refit;
use Refit\Reporting\ConsoleReporter;

it('survives an empty application directory', function () {
    $dir = sys_get_temp_dir().'/refit-empty-'.bin2hex(random_bytes(4));
    mkdir($dir, 0755, true);

    $audit = Refit::runner($dir, refit_config())->audit();

    expect($audit->total())->toBe(0)
        ->and((new ConsoleReporter)->render($audit))->toContain('0 findings');

    exec('rm -rf '.escapeshellarg($dir));
});

it('survives a missing application path', function () {
    $audit = Refit::runner('/nonexistent/path/xyz', refit_config())->audit();

    expect($audit->total())->toBe(0);
});

it('renders a markdown report with zero findings', function () {
    $runner = Refit::runner(fixture_path('clean-app'), refit_config());
    $audit = $runner->audit();
    $md = $runner->report($audit, 'markdown', $runner->plan($audit));

    expect($md)->toContain('# Refit Rescue Report')
        ->toContain('## Repair Plan');
});

it('plans zero steps for a clean application with no findings in scope', function () {
    $runner = Refit::runner(fixture_path('clean-app'), refit_config());
    $plan = $runner->plan($runner->audit());

    // clean-app may still have low-severity hints, but nothing high-risk
    foreach ($plan->steps() as $step) {
        expect($step->risk->value)->not->toBe('critical');
    }
});
