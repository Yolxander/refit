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

            $findings->push(new Finding(
                id: Finding::makeId($this->key(), $route->file, $route->line, $route->uri),
                rule: $this->key(),
                title: sprintf('Mutating route "%s" has no authorization', $route->uri),
                description: sprintf(
                    '%s %s dispatches to %s::%s with no policy, authorize() call, or can middleware.',
                    implode('/', $route->methods),
                    $route->uri,
                    $controller->basename(),
                    $route->actionMethod ?? '__invoke',
                ),
                severity: Severity::High,
                category: Category::Security,
                confidence: Confidence::Medium,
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
