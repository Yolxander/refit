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
            $groups = $this->groupSpans($file);
            $this->collectVerbs($inventory, $file, $groups);
            $this->collectMatch($inventory, $file, $groups);
            $this->collectResources($inventory, $file, $groups);
        }
    }

    /**
     * Middleware inherited from enclosing `Route::middleware(...)->group(...)`
     * blocks. Real applications nest almost everything inside auth groups;
     * without this the audit sees protected routes as unprotected.
     *
     * @return array<int, array{start: int, end: int, middleware: array<int, string>}>
     */
    private function groupSpans($file): array
    {
        $spans = [];
        $pattern = '/Route::(?:middleware|prefix|name|domain|controller|withoutMiddleware)\s*\([^;{]*?\)(?:\s*->\s*(?:middleware|prefix|name|domain|controller|withoutMiddleware)\s*\([^;{]*?\))*\s*->group\s*\(/s';

        if (! preg_match_all($pattern, $file->contents, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($matches[0] as [$chain, $offset]) {
            // brace-match the closure body: find the first { after the chain
            $open = strpos($file->contents, '{', $offset + strlen($chain));
            if ($open === false) {
                continue;
            }

            $depth = 0;
            $end = null;
            for ($i = $open, $len = strlen($file->contents); $i < $len; $i++) {
                $char = $file->contents[$i];
                if ($char === '{') {
                    $depth++;
                } elseif ($char === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $end = $i;
                        break;
                    }
                }
            }

            if ($end !== null) {
                $spans[] = [
                    'start' => $offset,
                    'end' => $end,
                    'middleware' => $this->middlewareFrom($chain),
                ];
            }
        }

        return $spans;
    }

    /**
     * @param  array<int, array{start: int, end: int, middleware: array<int, string>}>  $groups
     * @return array<int, string>
     */
    private function inheritedMiddleware(array $groups, int $offset): array
    {
        $middleware = [];
        foreach ($groups as $span) {
            if ($offset > $span['start'] && $offset < $span['end']) {
                $middleware = array_merge($middleware, $span['middleware']);
            }
        }

        return array_values(array_unique($middleware));
    }

    private function collectVerbs(AppInventory $inventory, $file, array $groups = []): void
    {
        $pattern = '/Route::('.self::VERBS.'|any)\(\s*[\'"]([^\'"]*)[\'"]([^;]*);/s';

        foreach ($file->matchAll($pattern) as $m) {
            $verb = strtoupper($m['groups'][1]);
            $methods = $verb === 'ANY'
                ? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']
                : [$verb];

            $this->pushRoute($inventory, $file, $m['groups'][2], $m['groups'][3], $methods, $m['line'], $this->inheritedMiddleware($groups, $m['offset']));
        }
    }

    private function collectMatch(AppInventory $inventory, $file, array $groups = []): void
    {
        foreach ($file->matchAll('/Route::match\(\s*\[([^\]]+)\]\s*,\s*[\'"]([^\'"]*)[\'"]([^;]*);/s') as $m) {
            preg_match_all('/[\'"]([A-Za-z]+)[\'"]/', $m['groups'][1], $verbs);

            $this->pushRoute(
                $inventory, $file, $m['groups'][2], $m['groups'][3],
                array_map('strtoupper', $verbs[1] ?? ['GET']), $m['line'], $this->inheritedMiddleware($groups, $m['offset']),
            );
        }
    }

    private function collectResources(AppInventory $inventory, $file, array $groups = []): void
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
                    middleware: array_values(array_unique(array_merge($this->inheritedMiddleware($groups, $m['offset']), $this->middlewareFrom($m['groups'][4])))),
                    name: null,
                    file: $file->relativePath,
                    line: $m['line'],
                );
            }
        }
    }

    private function pushRoute(AppInventory $inventory, $file, string $uri, string $tail, array $methods, int $line, array $inherited = []): void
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
            middleware: array_values(array_unique(array_merge($inherited, $this->middlewareFrom($tail)))),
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

        foreach (preg_match_all('/(?:->|::)middleware\(([^)]*)\)/s', $tail, $mm) ? $mm[1] : [] as $arg) {
            preg_match_all('/[\'"]([\w:.,\\\\-]+)[\'"]/', $arg, $tokens);
            foreach ($tokens[1] ?? [] as $token) {
                $middleware[] = $token;
            }
        }

        return $middleware;
    }
}
