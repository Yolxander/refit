<?php

use Refit\Domain\Category;
use Refit\Domain\Severity;
use Refit\Refit;

it('finds the seeded slop patterns in sloppy-app', function () {
    $audit = Refit::runner(fixture_path('sloppy-app'), refit_config())->audit();
    $rules = $audit->findings->pluck('rule')->unique()->values()->all();

    expect($rules)->toContain(
        'security.missing-policy',
        'security.mass-assignment',
        'security.raw-sql',
        'database.n-plus-one',
        'database.unsafe-migration',
        'architecture.logic-in-blade',
        'architecture.fat-controller',
        'reliability.debug-leftovers',
        'testing.missing-tests',
        'hygiene.dead-route',
        'hygiene.unused-dependency',
    );
});

it('rates interpolated raw SQL as critical', function () {
    $audit = Refit::runner(fixture_path('sloppy-app'), refit_config())->audit();

    $raw = $audit->byRule('security.raw-sql')->first();

    expect($raw->severity)->toBe(Severity::Critical)
        ->and($raw->file)->toBe('app/Http/Controllers/AdminController.php');
});

it('finds almost nothing on clean-app', function () {
    $audit = Refit::runner(fixture_path('clean-app'), refit_config())->audit();
    $counts = $audit->severityCounts();

    expect($counts['critical'] + $counts['high'])->toBe(0);
});

it('produces stable, deterministic finding ids', function () {
    $a = Refit::runner(fixture_path('sloppy-app'), refit_config())->audit();
    $b = Refit::runner(fixture_path('sloppy-app'), refit_config())->audit();

    expect($a->findings->pluck('id')->sort()->values())
        ->toEqual($b->findings->pluck('id')->sort()->values());
});

it('honours disabled rules and severity overrides', function () {
    $config = refit_config([
        'rules' => [
            'disabled' => ['hygiene.unused-dependency'],
            'severity_overrides' => ['architecture.fat-controller' => 'critical'],
        ],
    ]);

    $audit = Refit::runner(fixture_path('sloppy-app'), $config)->audit();

    expect($audit->byRule('hygiene.unused-dependency'))->toHaveCount(0)
        ->and($audit->byRule('architecture.fat-controller')->first()->severity)
        ->toBe(Severity::Critical);
});
