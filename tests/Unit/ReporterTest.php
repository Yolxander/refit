<?php

use Refit\Refit;
use Refit\Reporting\JsonReporter;
use Refit\Reporting\MarkdownReporter;
use Refit\Reporting\SarifReporter;

it('renders a client-ready markdown report', function () {
    $runner = Refit::runner(fixture_path('sloppy-app'), refit_config(['report' => ['client_name' => 'Acme Shops']]));
    $audit = $runner->audit();
    $plan = $runner->plan($audit);

    $md = (new MarkdownReporter(['report' => ['client_name' => 'Acme Shops']]))->render($audit, $plan);

    expect($md)->toContain('# Refit Rescue Report')
        ->toContain('**Client:** Acme Shops')
        ->toContain('| Critical |')
        ->toContain('## Repair Plan')
        ->toContain('## Findings')
        ->toContain('security.mass-assignment');
});

it('renders valid json and sarif', function () {
    $runner = Refit::runner(fixture_path('sloppy-app'), refit_config());
    $audit = $runner->audit();

    $json = json_decode((new JsonReporter)->render($audit), true);
    expect($json['total_findings'])->toBe($audit->total())
        ->and($json['findings'][0])->toHaveKeys(['id', 'rule', 'severity']);

    $sarif = json_decode((new SarifReporter)->render($audit), true);
    expect($sarif['version'])->toBe('2.1.0')
        ->and($sarif['runs'][0]['tool']['driver']['name'])->toBe('refit')
        ->and($sarif['runs'][0]['results'])->not->toBeEmpty();
});
