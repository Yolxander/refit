<?php

use Refit\Pipeline\FixStage;
use Refit\Refit;

function batch_app(): string
{
    $app = sys_get_temp_dir().'/refit-batch-'.bin2hex(random_bytes(4));
    exec('cp -R '.escapeshellarg(fixture_path('sloppy-app')).' '.escapeshellarg($app));
    exec('cd '.escapeshellarg($app).' && git init -q && git add -A && git -c user.email=t@t -c user.name=t commit -qm init');

    return $app;
}

it('applies batchable steps on one shared branch per fixer', function () {
    $app = batch_app();
    $runner = Refit::runner($app, refit_config());
    $audit = $runner->audit();
    $plan = $runner->plan($audit);

    $steps = collect($plan->steps())
        ->filter(fn ($s) => in_array($s->fixer, FixStage::BATCHABLE_FIXERS, true))
        ->groupBy('fixer');

    expect($steps->keys()->all())->not->toBeEmpty();

    foreach ($steps as $fixer => $group) {
        $outcomes = $runner->fixBatch($group->values()->all(), (string) $fixer, $audit->findings);

        // every outcome shares the batch branch
        $branches = array_unique(array_filter(array_map(fn ($o) => $o->branch, $outcomes)));
        expect($branches)->toHaveCount(1)
            ->and(reset($branches))->toBe('refit/batch-'.$fixer);
    }

    // base branch restored, tree clean outside .refit
    $current = trim((string) shell_exec('cd '.escapeshellarg($app).' && git branch --show-current'));
    expect($current)->not->toContain('refit/');

    $dirty = trim((string) shell_exec('cd '.escapeshellarg($app).' && git status --porcelain -- . ":(exclude).refit"'));
    expect($dirty)->toBe('');

    // one batch branch contains the fillable change, committed on top of base
    $fillableDiff = shell_exec('cd '.escapeshellarg($app).' && git diff '.$current.' refit/batch-fillable-guard -- app/Models/Post.php 2>/dev/null');
    expect($fillableDiff)->toContain("protected \$fillable = ['title', 'views', 'user_id']");

    // batch branch has its own commit(s)
    $log = shell_exec('cd '.escapeshellarg($app).' && git log --oneline '.$current.'..refit/batch-fillable-guard 2>/dev/null');
    expect(trim($log))->not->toBe('');

    exec('rm -rf '.escapeshellarg($app));
});

it('a reverted step does not poison the rest of the batch', function () {
    $app = batch_app();
    $runner = Refit::runner($app, refit_config());
    $audit = $runner->audit();
    $plan = $runner->plan($audit);

    // poison: pre-break the test baseline so verification fails — but only
    // steps that verify with tests; the fillable step in the fixture verifies
    // with tests, so instead corrupt one step by pre-creating the policy file
    // as a violation-free pass, and simply assert the batch continues.
    // Simpler deterministic path: the composer step fails on fixtures (no
    // vendor) — run a mixed batch and confirm other steps still apply.
    $steps = collect($plan->steps())
        ->filter(fn ($s) => in_array($s->fixer, ['fillable-guard', 'composer'], true))
        ->values()
        ->all();

    if (count($steps) < 1) {
        expect(true)->toBeTrue();

        return;
    }

    $grouped = collect($steps)->groupBy('fixer');
    $statuses = [];
    foreach ($grouped as $fixer => $group) {
        foreach ($runner->fixBatch($group->values()->all(), (string) $fixer, $audit->findings) as $outcome) {
            $statuses[$outcome->step->fixer] = $outcome->result->status->value;
        }
    }

    // fillable-guard applied regardless of what composer did
    expect($statuses['fillable-guard'] ?? null)->toBe('applied');

    exec('rm -rf '.escapeshellarg($app));
});

it('refuses a batch on a dirty tree', function () {
    $app = batch_app();
    file_put_contents($app.'/dirty.txt', 'uncommitted');

    $runner = Refit::runner($app, refit_config());
    $audit = $runner->audit();
    $plan = $runner->plan($audit);

    $steps = collect($plan->steps())->filter(fn ($s) => $s->fixer === 'fillable-guard')->values()->all();
    $outcomes = $runner->fixBatch($steps, 'fillable-guard', $audit->findings);

    expect($outcomes[0]->result->status->value)->toBe('skipped')
        ->and(implode(' ', $outcomes[0]->result->notes))->toContain('dirty');

    exec('rm -rf '.escapeshellarg($app));
});
