<?php

use Refit\Execution\Safety\PatchValidator;
use Refit\Domain\Risk;
use Refit\Planning\ValueObjects\RepairStep;

function stepWith(array $declared): RepairStep
{
    return new RepairStep(
        id: 's1', sequence: 1, title: 't', rationale: 'r',
        findingIds: [], fixer: 'agent', risk: Risk::High,
        requiresApproval: true, declaredFiles: $declared,
        verifyWith: ['tests'],
    );
}

it('rejects changes to protected and undeclared files', function () {
    $v = new PatchValidator;

    $violations = $v->validate(
        ['config/app.php', 'app/Models/Other.php'],
        null,
        stepWith(['app/Models/Post.php']),
        refit_config(),
    );

    expect($violations)->toHaveCount(3)
        ->and(implode(' ', $violations))
        ->toContain('protected path: config/app.php')
        ->toContain('undeclared file: app/Models/Other.php');
});

it('rejects secret-shaped strings in diffs', function () {
    $v = new PatchValidator;

    $violations = $v->validate(
        ['app/Models/Post.php'],
        '+ $key = "AKIAIOSFODNN7EXAMPLE";',
        stepWith(['app/Models/Post.php']),
        refit_config(),
    );

    expect($violations)->toContain('Diff contains a secret-shaped string.');
});

it('enforces the per-step file cap', function () {
    $v = new PatchValidator;
    $many = array_map(fn ($i) => "app/F{$i}.php", range(1, 20));

    $violations = $v->validate($many, null, stepWith($many), refit_config());

    expect($violations)->toContain('Change touches 20 files, over the limit of 15.');
});
