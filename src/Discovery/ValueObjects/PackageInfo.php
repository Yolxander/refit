<?php

namespace Refit\Discovery\ValueObjects;

final readonly class PackageInfo
{
    public function __construct(
        public string $name,
        public string $constraint,
        public bool $dev,
        public bool $hasLaravelProvider = false,
    ) {}

    /**
     * Heuristic PHP namespace for a package: "laravel/sanctum" → "Laravel\Sanctum".
     * Good enough for unused-dependency detection at low confidence.
     */
    public function guessedNamespace(): string
    {
        $studly = fn (string $s) => str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $s)));

        // symfony component packages map to Symfony\Component\<Name>
        if (str_starts_with($this->name, 'symfony/') && ! in_array($this->name, ['symfony/runtime', 'symfony/flex'])) {
            return 'Symfony\\Component\\'.$studly(substr($this->name, strlen('symfony/')));
        }

        return implode('\\', array_map($studly, explode('/', $this->name)));
    }
}
