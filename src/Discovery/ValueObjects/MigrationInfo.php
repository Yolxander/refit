<?php

namespace Refit\Discovery\ValueObjects;

final readonly class MigrationInfo
{
    /**
     * @param  array<int, string>  $destructiveOps  e.g. dropColumn, dropIfExists
     */
    public function __construct(
        public string $file,
        public bool $hasDown,
        public bool $downIsEmpty,
        public array $destructiveOps,
    ) {}

    public function isUnsafe(): bool
    {
        return ! $this->hasDown || $this->downIsEmpty || $this->destructiveOps !== [];
    }
}
