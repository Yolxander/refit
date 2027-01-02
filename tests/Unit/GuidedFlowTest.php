<?php

use Refit\Console\Wizard\GuidedFlow;
use Refit\Console\Wizard\WizardIO;
use Refit\Refit;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Scripted WizardIO: answers are a queue of keys or closures.
 * A closure receives the offered options (key => label) and returns a key.
 * When the script is exhausted the provided default is chosen.
 */
final class FakeIO implements WizardIO
{
    /** @var array<int, string|Closure> */
    public array $selectScript;

    /** @var array<int, bool> */
    public array $confirmScript;

    /** @var array<int, array{prompt: string, options: array<string, string>}> */
    public array $selects = [];

    public function __construct(array $selectScript = [], array $confirmScript = [])
    {
        $this->selectScript = $selectScript;
        $this->confirmScript = $confirmScript;
    }

    public function select(string $prompt, array $options, ?string $default = null): string
    {
        $this->selects[] = ['prompt' => $prompt, 'options' => $options];

        $answer = array_shift($this->selectScript);
        if ($answer instanceof Closure) {
            return (string) $answer($options);
        }

        return $answer ?? $default ?? array_key_first($options);
    }

    public function confirm(string $question, bool $default = false): bool
    {
        $answer = array_shift($this->confirmScript);

        return $answer ?? $default;
    }
}

function wizard_app(bool $git = false): string
{
    $app = sys_get_temp_dir().'/refit-wiz-'.bin2hex(random_bytes(4));
    exec('cp -R '.escapeshellarg(fixture_path('sloppy-app')).' '.escapeshellarg($app));

    if ($git) {
        exec('cd '.escapeshellarg($app).' && git init -q && git add -A && git -c user.email=t@t -c user.name=t commit -qm init');
    }

    return $app;
}

function run_flow(string $app, FakeIO $io): string
{
    $output = new BufferedOutput;
    $flow = new GuidedFlow(Refit::runner($app, refit_config()), $io, $output);
    $flow->run();

    return $output->fetch();
}

it('shows the compact summary and exits immediately', function () {
    $app = wizard_app();
    $out = run_flow($app, new FakeIO(['exit']));

    expect($out)->toMatch('/Refit — \d+ findings in \d+ files/')
        ->and($out)->toContain('critical')
        ->and($out)->not->toContain('No findings');

    exec('rm -rf '.escapeshellarg($app));
});

it('drills into a finding and back out', function () {
    $app = wizard_app();
    $io = new FakeIO([
        'findings',
        fn (array $options) => array_key_first($options), // first (worst) finding
        'back',
        'exit',
    ]);
    $out = run_flow($app, $io);

    // detail view rendered: rule / severity / description lines
    expect($out)->toContain('rule')
        ->and($out)->toContain('severity')
        ->and($out)->toContain('security.');

    // the finding list was offered with file locations
    $findingMenu = $io->selects[1];
    expect(implode(' ', $findingMenu['options']))->toContain('app/');

    exec('rm -rf '.escapeshellarg($app));
});

it('previews a repair step without touching the tree', function () {
    $app = wizard_app(git: true);
    $before = file_get_contents($app.'/app/Models/Post.php');

    $io = new FakeIO([
        'plan',
        fn (array $options) => collect($options)->keys()->first(fn ($k) => str_contains($options[$k], 'fillable-guard')),
        'preview',
        'back',
        'exit',
    ]);
    $out = run_flow($app, $io);

    expect($out)->toContain('preview')
        ->and(file_get_contents($app.'/app/Models/Post.php'))->toBe($before);

    // preview created no refit branches
    $branches = shell_exec('cd '.escapeshellarg($app).' && git branch');
    expect($branches)->not->toContain('refit/');

    exec('rm -rf '.escapeshellarg($app));
});

it('applies a mechanical step through the wizard and records the session outcome', function () {
    $app = wizard_app(git: true);

    $io = new FakeIO(
        selectScript: [
            'plan',
            fn (array $options) => collect($options)->keys()->first(fn ($k) => str_contains($options[$k], 'fillable-guard')),
            'apply',
            'back',
            'exit',
        ],
        confirmScript: [true], // approve the risk confirm if asked
    );
    $out = run_flow($app, $io);

    expect($out)->toContain('applied')
        ->and($out)->toContain('refit/');

    // the step landed on its own branch; the base tree is untouched
    $diff = shell_exec('cd '.escapeshellarg($app).' && git diff --name-only $(git branch --show-current) $(git branch | grep refit/ | head -1 | tr -d " *") 2>/dev/null');
    expect(trim((string) $diff))->toContain('app/Models/Post.php');
    expect(file_get_contents($app.'/app/Models/Post.php'))->toContain('$guarded = []');

    exec('rm -rf '.escapeshellarg($app));
});

it('runs verification from the menu', function () {
    $app = wizard_app();
    $io = new FakeIO(['verify', 'exit'], [false]);
    $out = run_flow($app, $io);

    expect($out)->toContain('tests')
        ->and($out)->not->toContain('Baseline saved');

    exec('rm -rf '.escapeshellarg($app));
});

it('generates a report from the menu', function () {
    $app = wizard_app();
    $io = new FakeIO(['report', 'markdown', 'exit']);
    $out = run_flow($app, $io);

    expect($out)->toContain('Report written')
        ->and(is_file($app.'/.refit/report.md'))->toBeTrue();

    exec('rm -rf '.escapeshellarg($app));
});

it('applies mechanical fixes in batches from the wizard menu', function () {
    $app = wizard_app(git: true);

    // confirm the first batch group, decline the rest (script exhaustion → default false)
    $io = new FakeIO(['batch', 'exit'], [true]);
    $out = run_flow($app, $io);

    expect($out)->toContain('Batches are ordinary branches')
        ->and($out)->toMatch('/batch-(fillable-guard|policy-generator|composer)/');

    // base tree untouched — batches live on their own branches
    expect(file_get_contents($app.'/app/Models/Post.php'))->toContain('$guarded = []');

    exec('rm -rf '.escapeshellarg($app));
});
