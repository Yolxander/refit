<?php

namespace Refit\Analysis\Rules\Hygiene;

use Illuminate\Support\Collection;
use Refit\Analysis\AnalysisContext;
use Refit\Analysis\Analyzer;
use Refit\Domain\Category;
use Refit\Domain\Confidence;
use Refit\Domain\Finding;
use Refit\Domain\Severity;

/**
 * Routes pointing at App controllers or methods that do not exist —
 * leftovers of churned generated code.
 */
final class DeadRouteRule implements Analyzer
{
    public function key(): string
    {
        return 'hygiene.dead-route';
    }

    public function analyze(AnalysisContext $context): Collection
    {
        $findings = collect();
        $reported = [];

        foreach ($context->inventory->routes as $route) {
            if ($route->controller === null) {
                continue;
            }

            // Only judge routes targeting application code
            if (! str_starts_with(ltrim($route->controller, '\\'), 'App\\') && $context->inventory->controllerFor($route->controller) === null) {
                if (str_starts_with($route->controller, 'App') || ! str_contains($route->controller, '\\')) {
                    $key = 'missing:'.$route->controller;
                    if (isset($reported[$key])) {
                        continue;
                    }
                    $reported[$key] = true;
                    $findings->push($this->finding(
                        $route,
                        'Route points at a missing controller',
                        sprintf('%s does not exist among the %d collected controllers.', $route->controller, count($context->inventory->controllers)),
                    ));

                    continue;
                }

                continue;
            }

            $controller = $context->inventory->controllerFor($route->controller);
            if ($controller === null) {
                continue;
            }

            if ($route->actionMethod !== null && $route->actionMethod !== '__invoke'
                && ! in_array($route->actionMethod, $controller->publicMethods, true)) {
                $key = 'method:'.$route->controller.'@'.$route->actionMethod;
                if (isset($reported[$key])) {
                    continue;
                }
                $reported[$key] = true;
                $findings->push($this->finding(
                    $route,
                    'Route points at a missing controller method',
                    sprintf('%s has no public method %s().', $controller->basename(), $route->actionMethod),
                ));
            }
        }

        return $findings;
    }

    private function finding($route, string $title, string $description): Finding
    {
        return new Finding(
            id: Finding::makeId($this->key(), $route->file, $route->line, $route->uri),
            rule: $this->key(),
            title: $title,
            description: sprintf('%s %s — %s', implode('/', $route->methods), $route->uri, $description),
            severity: Severity::Low,
            category: Category::Hygiene,
            confidence: Confidence::Medium,
            file: $route->file,
            line: $route->line,
            evidence: ['route' => $route->uri, 'controller' => $route->controller, 'action' => $route->actionMethod],
            metadata: ['fixer' => 'agent'],
        );
    }
}
