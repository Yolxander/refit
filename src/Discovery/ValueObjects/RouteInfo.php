<?php

namespace Refit\Discovery\ValueObjects;

final readonly class RouteInfo
{
    /**
     * @param  array<int, string>  $methods  HTTP verbs, uppercased
     */
    public function __construct(
        public array $methods,
        public string $uri,
        public ?string $controller,
        public ?string $actionMethod,
        public array $middleware,
        public ?string $name,
        public string $file,
        public int $line,
    ) {}

    public function isMutating(): bool
    {
        return array_intersect($this->methods, ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];
    }

    public function isClosure(): bool
    {
        return $this->controller === null;
    }
}
