<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\RouteInfo;

/**
 * Parses routes/*.php directly rather than calling `artisan route:list`:
 * a rescued application frequently cannot boot, which is exactly when the
 * audit is needed most.
 */
final class RouteCollector implements Collector
{
    private const VERBS = 'get|post|put|patch|delete|options|head';

    public function key(): string
    {
        return 'routes';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        foreach ($context->phpFilesIn('routes') as $file) {
            $this->collectVerbs($inventory, $file);
            $this->collectMatch($inventory, $file);
            $this->collectResources($inventory, $file);
        }
    }

    private function collectVerbs(AppInventory $inventory, $file): void
    {
        $pattern = '/Route::('.self::VERBS.'|any)\(\s*[\'"]([^\'"]*)[\'"]([^;]*);/s';

        foreach ($file->matchAll($pattern) as $m) {
            $verb = strtoupper($m['groups'][1]);
            $methods = $verb === 'ANY'
                ? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']
                : [$verb];

            $this->pushRoute($inventory, $file, $m['groups'][2], $m['groups'][3], $methods, $m['line']);
        }
    }

    private function collectMatch(AppInventory $inventory, $file): void
    {
        foreach ($file->matchAll('/Route::match\(\s*\[([^\]]+)\]\s*,\s*[\'"]([^\'"]*)[\'"]([^;]*);/s') as $m) {
            preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', $m['groups'][1], $verbs);

            $this->pushRoute(
                $inventory, $file, $m['groups'][2], $m['groups'][3],
                array_map('strtoupper', $verbs[1] ?? ['GET']), $m['line'],
            );
        }
    }

    private function collectResources(AppInventory $inventory, $file): void
    {
        foreach ($file->matchAll('/Route::(apiResource|resource)\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)::class([^;]*);/s') as $m) {
            $controller = $file->resolveClass($m['groups'][3]);
            $apiOnly = $m['groups'][1] === 'apiResource';

            $map = $apiOnly
                ? ['index' => ['GET'], 'store' => ['POST'], 'show' => ['GET'], 'update' => ['PUT', 'PATCH'], 'destroy' => ['DELETE']]
                : ['index' => ['GET'], 'create' => ['GET'], 'store' => ['POST'], 'show' => ['GET'], 'edit' => ['GET'], 'update' => ['PUT', 'PATCH'], 'destroy' => ['DELETE']];

            foreach ($map as $method => $verbs) {
                $uri = $m['groups'][2].($method === 'create' ? '/create' : ($method === 'edit' ? '/{id}/edit' : ''));
                $inventory->routes[] = new RouteInfo(
                    methods: $verbs,
                    uri: $uri,
                    controller: $controller,
                    actionMethod: $method,
                    middleware: $this->middlewareFrom($m['groups'][4]),
                    name: null,
                    file: $file->relativePath,
                    line: $m['line'],
                );
            }
        }
    }

    private function pushRoute(AppInventory $inventory, $file, string $uri, string $tail, array $methods, int $line): void
    {
        [$controller, $actionMethod] = $this->actionFrom($file, $tail);

        $name = null;
        if (preg_match('/->name\(\s*[\'"]([^\'"]+)[\'"]/', $tail, $nm)) {
            $name = $nm[1];
        }

        $inventory->routes[] = new RouteInfo(
            methods: $methods,
            uri: $uri,
            controller: $controller,
            actionMethod: $actionMethod,
            middleware: $this->middlewareFrom($tail),
            name: $name,
            file: $file->relativePath,
            line: $line,
        );
    }

    /** @return array{0: ?string, 1: ?string} */
    private function actionFrom($file, string $tail): array
    {
        // [PostController::class, 'store']
        if (preg_match('/\[\s*([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)::class\s*,\s*[\'"]([A-Za-z_][A-Za-z0-9_]*)[\'"]\s*\]/', $tail, $m)) {
            return [$file->resolveClass($m[1]), $m[2]];
        }

        // 'PostController@store' (legacy string syntax)
        if (preg_match('/[\'"]([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)@([A-Za-z_][A-Za-z0-9_]*)[\'"]/', $tail, $m)) {
            return [$file->resolveClass($m[1]), $m[2]];
        }

        // Single-action: SomeController::class (invokable)
        if (preg_match('/([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)::class/', $tail, $m)) {
            return [$file->resolveClass($m[1]), '__invoke'];
        }

        return [null, null];
    }

    /** @return array<int, string> */
    private function middlewareFrom(string $tail): array
    {
        $middleware = [];

        foreach (preg_match_all('/->middleware\(([^)]*)\)/s', $tail, $mm) ? $mm[1] : [] as $arg) {
            preg_match_all('/[\'"]([\w:.,\\\\-]+)[\'"]/', $arg, $tokens);
            foreach ($tokens[1] ?? [] as $token) {
                $middleware[] = $token;
            }
        }

        return $middleware;
    }
}
