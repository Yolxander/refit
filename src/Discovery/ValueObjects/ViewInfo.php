<?php

namespace Refit\Discovery\ValueObjects;

final readonly class ViewInfo
{
    public function __construct(
        public string $file,
        public int $loc,
        public bool $hasDbCalls,
        public bool $hasSideEffects,
    ) {}
}
