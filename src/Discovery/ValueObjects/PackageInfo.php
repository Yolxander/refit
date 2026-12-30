<?php

namespace Refit\Discovery\ValueObjects;

final readonly class PackageInfo
{
    public function __construct(
        public string $name,
        public string $constraint,
        public bool $dev,
    ) {}

    /**
     * Heuristic PHP namespace for a package: "laravel/sanctum" → "Laravel\Sanctum".
     * Good enough for unused-dependency detection at low confidence.
     */
    public function guessedNamespace(): string
    {
        $studly = fn (string $s) => str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $s)));

        return implode('\\', array_map($studly, explode('/', $this->name)));
    }
}
