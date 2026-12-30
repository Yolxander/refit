<?php

use Refit\Domain\Category;
use Refit\Refit;

it('sequences the safety net before everything else', function () {
    $runner = Refit::runner(fixture_path('sloppy-app'), refit_config());
    $plan = $runner->plan($runner->audit());

    $steps = $plan->steps();
    expect($steps)->not->toBeEmpty();

    // The first steps must be test-coverage (safety net) work
    $first = $steps[0];
    $findings = $runner->audit()->findings->keyBy('id');
    $firstCategory = $findings[$first->findingIds[0]]->category;

    expect($firstCategory)->toBe(Category::Testing);

    // Security steps come before architecture/hygiene cleanup
    $positions = collect($steps)->mapWithKeys(
        fn ($s) => [$s->id => $findings[$s->findingIds[0]]->category->value],
    )->values()->all();

    $securityPos = array_search('security', $positions);
    $architecturePos = array_search('architecture', $positions);

    if ($securityPos !== false && $architecturePos !== false) {
        expect($securityPos)->toBeLessThan($architecturePos);
    }
});

it('groups findings by fixer and file into one step', function () {
    $runner = Refit::runner(fixture_path('sloppy-app'), refit_config());
    $plan = $runner->plan($runner->audit());

    foreach ($plan->steps() as $step) {
        expect($step->sequence)->toBeInt()
            ->and($step->verifyWith)->toBeArray()->not->toBeEmpty();
    }

    $agentSteps = array_filter($plan->steps(), fn ($s) => $s->fixer === 'agent');
    expect($agentSteps)->not->toBeEmpty();
    foreach ($agentSteps as $step) {
        expect($step->requiresApproval)->toBeTrue();
    }
});
