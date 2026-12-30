<?php

namespace Refit\Discovery\ValueObjects;

final readonly class ControllerInfo
{
    public function __construct(
        public string $fqcn,
        public string $file,
        public array $publicMethods,
        public int $loc,
        public bool $hasAuthorizationSignals,
        public array $referencedModels,
    ) {}

    public function basename(): string
    {
        return basename(str_replace('\\', '/', $this->fqcn));
    }
}
