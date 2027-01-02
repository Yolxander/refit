<?php

use Refit\Refit;

/**
 * Builds a minimal app whose routes exercise real-world middleware shapes.
 */
function policy_app(string $routes): string
{
    $app = sys_get_temp_dir().'/refit-pol-'.bin2hex(random_bytes(4));
    mkdir($app.'/app/Http/Controllers', 0755, true);
    mkdir($app.'/app/Models', 0755, true);
    mkdir($app.'/routes', 0755, true);

    file_put_contents($app.'/routes/web.php', $routes);
    file_put_contents($app.'/app/Http/Controllers/PostController.php', <<<'PHP'
<?php

namespace App\Http\Controllers;

use App\Models\Post;

class PostController extends Controller
{
    public function destroy(Post $post)
    {
        $post->delete();
    }
}
PHP);
    file_put_contents($app.'/app/Models/Post.php', "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Post extends Model {}\n");

    return $app;
}

function missing_policy_findings(string $app): array
{
    return Refit::runner($app, refit_config())->audit()->findings
        ->where('rule', 'security.missing-policy')
        ->values()
        ->all();
}

function cleanup_app(string $app): void
{
    exec('rm -rf '.escapeshellarg($app));
}

it('inherits auth middleware from Route::middleware groups', function () {
    $app = policy_app(<<<'PHP'
<?php

use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);
});
PHP);

    $findings = missing_policy_findings($app);

    // authenticated but no object-level authz → downgraded, not high
    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity->value)->toBe('medium')
        ->and($findings[0]->confidence->value)->toBe('low')
        ->and($findings[0]->title)->toContain('object-level');

    cleanup_app($app);
});

it('suppresses routes behind group can: middleware entirely', function () {
    $app = policy_app(<<<'PHP'
<?php

use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:manage-posts')->group(function () {
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);
});
PHP);

    expect(missing_policy_findings($app))->toHaveCount(0);

    cleanup_app($app);
});

it('still flags unprotected mutations as high severity', function () {
    $app = policy_app(<<<'PHP'
<?php

use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::delete('/posts/{post}', [PostController::class, 'destroy']);
PHP);

    $findings = missing_policy_findings($app);
    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity->value)->toBe('high');

    cleanup_app($app);
});

it('handles nested groups', function () {
    $app = policy_app(<<<'PHP'
<?php

use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::prefix('admin')->group(function () {
        Route::delete('/posts/{post}', [PostController::class, 'destroy']);
    });
});

// outside the group entirely: still high
Route::delete('/open/{post}', [PostController::class, 'destroy']);
PHP);

    $findings = missing_policy_findings($app);
    expect($findings)->toHaveCount(2);

    $byUri = collect($findings)->keyBy(fn ($f) => $f->evidence['route']);
    expect($byUri['/posts/{post}']->severity->value)->toBe('medium')
        ->and($byUri['/open/{post}']->severity->value)->toBe('high');

    cleanup_app($app);
});
