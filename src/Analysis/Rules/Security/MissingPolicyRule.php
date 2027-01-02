<?php

namespace Refit\Analysis\Rules\Security;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Mutating routes whose controller shows no authorization signals and
 * whose referenced models have no policy.
 */
final class MissingPolicyRule implements Analyzer
{
    public function key(): string
    {
        return 'security.missing-policy';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();

        foreach ($context->inventory->routes as $route) {
            if (! $route->isMutating() || $route->controller === null) {
                continue;
            }

            if ($this->hasAuthMiddleware($route->middleware)) {
                continue;
            }

            $controller = $context->inventory->controllerFor($route->controller);
            if ($controller === null || $controller->hasAuthorizationSignals) {
                continue;
            }

            $exposed = array_filter(
                $controller->referencedModels,
                fn (string $model) => ! $context->inventory->hasPolicyFor($model),
            );

            if ($exposed === [] && ! $this->uriHintsAtModel($route->uri, $context)) {
                continue;
            }

            // Authentication is not authorization, but it changes the
            // exploitability story: an unauthenticated mutation is an open
            // door, an authenticated one without object-level checks is an
            // IDOR risk that needs an account first.
            $authenticated = $this->hasAuthentication($route->middleware);

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $route->file, $route->line, $route->uri),
                rule: $this->key(),
                title: $authenticated
                    ? sprintf('Mutating route "%s" has no object-level authorization', $route->uri)
                    : sprintf('Mutating route "%s" has no authorization', $route->uri),
                description: sprintf(
                    '%s %s dispatches to %s::%s with no policy, authorize() call, or can middleware.%s',
                    implode('/', $route->methods),
                    $route->uri,
                    $controller->basename(),
                    $route->actionMethod ?? '__invoke',
                    $authenticated ? ' The route requires authentication but performs no per-object authorization (IDOR risk).' : '',
                ),
                severity: $authenticated ? Severity::Medium : Severity::High,
                category: Category::Security,
                confidence: $authenticated ? Confidence::Low : Confidence::Medium,
                file: $controller->file,
                line: $route->line,
                evidence: [
                    'route' => $route->uri,
                    'methods' => $route->methods,
                    'controller' => $controller->fqcn,
                    'unprotected_models' => array_values($exposed),
                ],
                metadata: [
                    'fixer' => 'policy-generator',
                    'declared_files' => array_values(array_map(
                        fn (string $m) => 'app/Policies/'.$m.'Policy.php',
                        $exposed,
                    )),
                ],
            ));
        }

        return $findings;
    }

    /**
     * Anything that requires a logged-in user: auth, auth:sanctum,
     * verified, or a custom middleware class with Authenticate in the name.
     *
     * @param  array<int, string>  $middleware
     */
    private function hasAuthentication(array $middleware): bool
    {
        foreach ($middleware as $m) {
            if (str_starts_with($m, 'auth') || str_starts_with($m, 'verified') || str_contains($m, 'Authenticate')) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, string>  $middleware */
    private function hasAuthMiddleware(array $middleware): bool
    {
        foreach ($middleware as $m) {
            if (str_starts_with($m, 'can:') || str_contains($m, 'Authorize')) {
                return true;
            }
        }

        return false;
    }

    private function uriHintsAtModel(string $uri, AnalysisContext $context): bool
    {
        foreach ($context->inventory->models as $model) {
            $plural = strtolower($model->basename()).'s';
            if (str_contains(strtolower($uri), $plural) || str_contains(strtolower($uri), strtolower($model->basename()))) {
                return true;
            }
        }

        return str_contains(strtolower($uri), 'admin');
    }
}
