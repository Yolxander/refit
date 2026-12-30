<?php

use Illuminate\Support\Collection;
use Refit\Ai\ProcessAgent;
use Refit\Domain\Risk;
use Refit\Execution\FixContext;
use Refit\Execution\Fixers\AgentFixer;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Support\ProcessRunner;

function agent_app(bool $git = true): string
{
    $app = sys_get_temp_dir().'/refit-agent-'.bin2hex(random_bytes(4));
    mkdir($app.'/app', 0755, true);
    file_put_contents($app.'/app/Target.php', "<?php\n// original\n");

    if ($git) {
        exec('cd '.escapeshellarg($app).' && git init -q && git add -A && git -c user.email=t@t -c user.name=t commit -qm init');
    }

    return $app;
}

function fake_agent(string $app, string $script): string
{
    $bin = $app.'/fake-agent';
    file_put_contents($bin, "#!/usr/bin/env php\n<?php\n".$script);
    chmod($bin, 0755);

    return $bin;
}

function agent_step(array $declared = ['app/Target.php']): RepairStep
{
    return new RepairStep(
        id: 's1', sequence: 1, title: 'Fix the thing', rationale: 'It is broken.',
        findingIds: [], fixer: 'agent', risk: Risk::High,
        requiresApproval: true, declaredFiles: $declared, verifyWith: ['tests'],
        guardrails: ['one-module-per-pr', 'tests-required'],
    );
}

function agent_context(string $app, array $configOverrides = []): FixContext
{
    return new FixContext(
        appPath: $app,
        config: refit_config(array_replace_recursive(['agent' => ['enabled' => true, 'driver' => 'process']], $configOverrides)),
        dryRun: false,
        process: new ProcessRunner,
        findings: new Collection,
    );
}

it('shells out, passes the prompt, and detects real changes via git', function () {
    $app = agent_app();
    $bin = fake_agent($app, <<<'PHP'
file_put_contents(__DIR__.'/captured.txt', $argv[2] ?? '');
file_put_contents(__DIR__.'/app/Target.php', "<?php\n// fixed by agent\n");
file_put_contents(__DIR__.'/app/Sneaky.php', "<?php\n// outside scope\n");
exit(0);
PHP);

    $result = (new ProcessAgent($bin))->repair(agent_step(), agent_context($app));

    expect($result->status)->toBe(FixStatus::Applied)
        // both files detected from git status, not guessed
        ->and($result->filesChanged)->toContain('app/Target.php')
        ->and($result->filesChanged)->toContain('app/Sneaky.php');

    // prompt carried the guardrails and the file contents
    $captured = file_get_contents($app.'/captured.txt');
    expect($captured)->toContain('Modify ONLY these files: app/Target.php')
        ->toContain('one-module-per-pr')
        ->toContain('// original')
        ->toContain('Fix the thing');

    exec('rm -rf '.escapeshellarg($app));
});

it('reports failure when the agent exits non-zero', function () {
    $app = agent_app();
    $bin = fake_agent($app, 'exit(3);');

    $result = (new ProcessAgent($bin))->repair(agent_step(), agent_context($app));

    expect($result->status)->toBe(FixStatus::Failed)
        ->and($result->filesChanged)->toBeEmpty();

    exec('rm -rf '.escapeshellarg($app));
});

it('detects nothing outside a git repo and falls back to declared files', function () {
    $app = agent_app(git: false);
    $bin = fake_agent($app, 'exit(0);');

    $result = (new ProcessAgent($bin))->repair(agent_step(), agent_context($app));

    expect($result->status)->toBe(FixStatus::Applied)
        ->and($result->filesChanged)->toBe(['app/Target.php']);

    exec('rm -rf '.escapeshellarg($app));
});

it('AgentFixer honours the config gate and file cap', function () {
    $app = agent_app();
    $fixer = new AgentFixer;

    // disabled by default
    $disabled = new FixContext(
        appPath: $app, config: refit_config(), dryRun: false,
        process: new ProcessRunner, findings: new Collection,
        agent: new ProcessAgent('/bin/true'),
    );
    expect($fixer->fix(agent_step(), $disabled)->status)->toBe(FixStatus::Skipped);

    // over the file cap
    $many = array_map(fn ($i) => "app/F{$i}.php", range(1, 9));
    $context = agent_context($app);
    $context = new FixContext(
        appPath: $app, config: $context->config, dryRun: false,
        process: new ProcessRunner, findings: new Collection,
        agent: new ProcessAgent('/bin/true'),
    );
    $result = $fixer->fix(agent_step($many), $context);
    expect($result->status)->toBe(FixStatus::Skipped)
        ->and($result->notes[0])->toContain('max_files_per_step');

    exec('rm -rf '.escapeshellarg($app));
});
