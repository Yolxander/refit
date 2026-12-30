<?php

namespace Refit\Discovery\ValueObjects;

final readonly class TestInfo
{
    /**
     * @param  array<int, string>  $referencedClasses  class basenames exercised by this file
     */
    public function __construct(
        public string $file,
        public array $referencedClasses,
    ) {}
}
