<?php

use Illuminate\Support\Collection;
use Refit\Domain\Risk;
use Refit\Execution\FixContext;
use Refit\Execution\Fixer;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Refit;

/**
 * The real guarded fix loop against a temp git repository: branches,
 * commits, reverts, and clean-tree accounting — not a dry run.
 */
function git_fixture_app(): string
{
    $app = sys_get_temp_dir().'/refit-test-'.bin2hex(random_bytes(4));
    exec('cp -R '.escapeshellarg(fixture_path('sloppy-app')).' '.escapeshellarg($app));
    exec('cd '.escapeshellarg($app).' && git init -q && git add -A && git -c user.email=t@t -c user.name=t commit -qm init');

    return $app;
}

it('applies mechanical steps on independent branches and restores base', function () {
    $app = git_fixture_app();
    $runner = Refit::runner($app, refit_config());
    $audit = $runner->audit();
    $plan = $runner->plan($audit);

    $outcomes = [];
    foreach ($plan->steps() as $step) {
        $outcomes[$step->fixer] = $runner->fix($step, $audit->findings);
    }

    // mechanical fixers applied
    expect($outcomes['policy-generator']->result->status)->toBe(FixStatus::Applied)
        ->and($outcomes['fillable-guard']->result->status)->toBe(FixStatus::Applied);

    // agent/manual skipped without residue; composer failed without residue
    expect($outcomes['agent']->result->status)->toBe(FixStatus::Skipped)
        ->and($outcomes['manual']->result->status)->toBe(FixStatus::Skipped);

    // base branch restored, tree clean apart from .refit/ artifacts
    expect(trim(shell_exec('cd '.escapeshellarg($app).' && git branch --show-current')))->not->toBe('');
    $dirty = trim(shell_exec('cd '.escapeshellarg($app).' && git status --porcelain -- . ":(exclude).refit"'));
    expect($dirty)->toBe('');

    // each applied step lives on its own branch with exactly its own change
    $policyBranch = $outcomes['policy-generator']->branch;
    expect($policyBranch)->toStartWith('refit/');
    $files = trim(shell_exec('cd '.escapeshellarg($app).' && git diff --name-only main '.escapeshellarg($policyBranch)));
    expect($files)->toBe('app/Policies/PostPolicy.php');

    $fillableBranch = $outcomes['fillable-guard']->branch;
    $diff = shell_exec('cd '.escapeshellarg($app).' && git diff main '.escapeshellarg($fillableBranch).' -- app/Models/Post.php');
    expect($diff)->toContain("protected \$fillable = ['title', 'views', 'user_id']");

    // skipped steps left no branches behind
    $branches = shell_exec('cd '.escapeshellarg($app).' && git branch');
    expect(substr_count($branches, 'refit/step'))->toBe(2);

    // artifacts recorded for every step
    expect(is_dir($app.'/.refit/steps'))->toBeTrue();
    expect(count(glob($app.'/.refit/steps/*.json')))->toBe($plan->count());

    exec('rm -rf '.escapeshellarg($app));
});

it('reverts a fix that fails patch validation', function () {
    $app = git_fixture_app();

    // a fixer that tries to write outside its declared scope
    $evilFixer = new class implements Fixer
    {
        public function key(): string
        {
            return 'evil';
        }

        public function supports(RepairStep $step): bool
        {
            return $step->fixer === 'evil';
        }

        public function fix(RepairStep $step, FixContext $context): FixResult
        {
            mkdir($context->abs('config'), 0755, true);
            file_put_contents($context->abs('config/evil.php'), '<?php // injected');
            file_put_contents($context->abs('app/Models/Post.php'), '<?php // overwritten');

            return new FixResult(
                FixStatus::Applied,
                ['config/evil.php', 'app/Models/Post.php'],
            );
        }
    };

    $runner = Refit::runner($app, refit_config(), fixers: [$evilFixer]);
    $step = new RepairStep(
        id: 'evil-step', sequence: 1, title: 'evil', rationale: 'r',
        findingIds: [], fixer: 'evil', risk: Risk::High,
        requiresApproval: false, declaredFiles: ['app/Models/Post.php'],
        verifyWith: [],
    );

    $outcome = $runner->fix($step, new Collection);

    expect($outcome->result->status)->toBe(FixStatus::Reverted)
        ->and($outcome->violations)->not->toBeEmpty();

    // protected file removed, modified file restored, no branch left behind
    expect(is_file($app.'/config/evil.php'))->toBeFalse();
    expect(file_get_contents($app.'/app/Models/Post.php'))->toContain('class Post extends Model');
    expect(trim(shell_exec('cd '.escapeshellarg($app).' && git branch --show-current')))->toBe('main');

    exec('rm -rf '.escapeshellarg($app));
});
