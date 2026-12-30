<?php

use Illuminate\Support\Collection;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Risk;
use Refit\Domain\Severity;
use Refit\Execution\FixContext;
use Refit\Execution\Fixers\FillableGuardFixer;
use Refit\Execution\Fixers\ManualFixer;
use Refit\Execution\Fixers\PolicyGeneratorFixer;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Support\ProcessRunner;

function tmp_app(): string
{
    $dir = sys_get_temp_dir().'/refit-'.bin2hex(random_bytes(4));
    mkdir($dir.'/app/Models', 0755, true);
    mkdir($dir.'/app/Policies', 0755, true);

    return $dir;
}

function fix_context(string $path, array $findings = [], bool $dryRun = false): FixContext
{
    return new FixContext(
        appPath: $path,
        config: refit_config(),
        dryRun: $dryRun,
        process: new ProcessRunner,
        findings: new Collection($findings),
    );
}

it('replaces an empty $guarded with an explicit $fillable from casts', function () {
    $app = tmp_app();
    file_put_contents($app.'/app/Models/Post.php', <<<'PHP'
<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Post extends Model
{
    protected $guarded = [];
    protected $casts = ['title' => 'string', 'views' => 'integer', 'password' => 'hashed'];
}
PHP);

    $step = new RepairStep(
        id: 's1', sequence: 1, title: 't', rationale: 'r',
        findingIds: [], fixer: 'fillable-guard', risk: Risk::Medium,
        requiresApproval: true, declaredFiles: ['app/Models/Post.php'],
        verifyWith: ['tests'],
    );

    $result = (new FillableGuardFixer)->fix($step, fix_context($app));

    expect($result->status)->toBe(FixStatus::Applied);
    $code = file_get_contents($app.'/app/Models/Post.php');
    expect($code)->toContain("protected \$fillable = ['title', 'views']");
    expect($code)->toContain("'password' => 'hashed'"); // stays in $casts, not in $fillable
    expect($code)->not->toContain('$guarded = []');
});

it('generates a deny-by-default policy skeleton', function () {
    $app = tmp_app();

    $finding = new Finding(
        id: 'f1', rule: 'security.missing-policy', title: 't', description: 'd',
        severity: Severity::High, category: Category::Security,
        confidence: Confidence::Medium, file: 'app/Http/Controllers/AdminController.php',
        evidence: ['unprotected_models' => ['Post']],
    );

    $step = new RepairStep(
        id: 's2', sequence: 2, title: 't', rationale: 'r',
        findingIds: ['f1'], fixer: 'policy-generator', risk: Risk::Medium,
        requiresApproval: true, declaredFiles: [], verifyWith: ['tests'],
    );

    $result = (new PolicyGeneratorFixer)->fix($step, fix_context($app, [$finding]));

    expect($result->status)->toBe(FixStatus::Applied)
        ->and($result->filesChanged)->toContain('app/Policies/PostPolicy.php');

    $policy = file_get_contents($app.'/app/Policies/PostPolicy.php');
    expect($policy)->toContain('class PostPolicy')
        ->toContain('return false;')
        ->toContain('use App\Models\Post;');
});

it('never applies manual steps', function () {
    $step = new RepairStep(
        id: 's3', sequence: 3, title: 't', rationale: 'unsafe migration',
        findingIds: [], fixer: 'manual', risk: Risk::High,
        requiresApproval: true, declaredFiles: [], verifyWith: ['tests'],
    );

    $result = (new ManualFixer)->fix($step, fix_context(tmp_app()));

    expect($result->status)->toBe(FixStatus::Skipped);
});
