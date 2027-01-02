<?php

it('runs refit:audit and writes artifacts', function () {
    $this->artisan('refit:audit', ['--path' => fixture_path('sloppy-app')])
        ->assertExitCode(0);

    expect(is_file(fixture_path('sloppy-app').'/.refit/audit.json'))->toBeTrue();

    $audit = json_decode(file_get_contents(fixture_path('sloppy-app').'/.refit/audit.json'), true);
    expect($audit['total_findings'])->toBeGreaterThan(5);
});

it('runs refit:plan with the repair sequence', function () {
    $this->artisan('refit:plan', ['--path' => fixture_path('sloppy-app')])
        ->assertExitCode(0);

    expect(is_file(fixture_path('sloppy-app').'/.refit/plan.json'))->toBeTrue();
});

it('runs refit:report with a client name', function () {
    $this->artisan('refit:report', [
        '--path' => fixture_path('sloppy-app'),
        '--format' => 'markdown',
        '--client' => 'Acme Shops',
    ])->assertExitCode(0);

    $md = file_get_contents(fixture_path('sloppy-app').'/.refit/report.md');
    expect($md)->toContain('Acme Shops')->toContain('## Repair Plan');
});

it('runs refit:verify as a graceful no-op on a fixture', function () {
    $this->artisan('refit:verify', ['--path' => fixture_path('sloppy-app')])
        ->assertExitCode(0);
});

it('refits fix in dry-run mode without touching files', function () {
    $fixture = fixture_path('sloppy-app');
    $model = file_get_contents($fixture.'/app/Models/Post.php');

    $this->artisan('refit:fix', [
        '--path' => $fixture,
        '--all' => true,
        '--dry-run' => true,
        '--no-git' => true,
    ])->assertExitCode(0);

    expect(file_get_contents($fixture.'/app/Models/Post.php'))->toBe($model);
});

afterEach(fn () => @exec('rm -rf '.escapeshellarg(fixture_path('sloppy-app').'/.refit')));

it('refit prints the compact summary and scriptable-command hint when stdin is not a tty', function () {
    // phpunit's stdin is never a tty — the same situation as CI and pipes
    $this->artisan('refit', ['--path' => fixture_path('sloppy-app')])
        ->expectsOutputToContain('Refit')
        ->expectsOutputToContain('refit:audit')
        ->assertExitCode(0);
});
it('refit:audit output is compact: grouped rules, capped list, overflow note', function () {
    $runner = Refit\Refit::runner(fixture_path('sloppy-app'), refit_config());
    $audit = $runner->audit();
    $rendered = $runner->report($audit, 'console');

    expect($rendered)->toMatch('/\d+ findings in \d+ files/')
        ->toContain('Rule')           // grouped table present
        ->toContain('Count')
        ->toContain('more findings')  // overflow note — full dump is gone
        ->not->toContain('repair plan');
});

it('refit:plan does not reprint the audit findings tables', function () {
    $runner = Refit\Refit::runner(fixture_path('sloppy-app'), refit_config());
    $audit = $runner->audit();
    $plan = $runner->plan($audit);
    $rendered = $runner->report($audit, 'console', $plan);

    expect($rendered)->toContain('Repair plan')
        ->not->toContain('more findings')  // audit detail suppressed
        ->not->toMatch('/Rule\s+Count/');
});
