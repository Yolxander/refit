<?php

namespace Refit\Discovery\ValueObjects;

final readonly class ModelInfo
{
    /**
     * @param  array<int, string>|null  $fillable  null when the property is absent
     * @param  array<int, string>|null  $guarded   null when the property is absent
     * @param  array<int, string>  $relationships  relationship method names
     */
    public function __construct(
        public string $fqcn,
        public string $file,
        public ?array $fillable,
        public ?array $guarded,
        public array $casts,
        public array $relationships,
    ) {}

    public function basename(): string
    {
        return basename(str_replace('\\', '/', $this->fqcn));
    }

    public function isUnguarded(): bool
    {
        return $this->fillable === null && $this->guarded === null;
    }

    public function isFullyUnguarded(): bool
    {
        return $this->guarded === [];
    }
}
