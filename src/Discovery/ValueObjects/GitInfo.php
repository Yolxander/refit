<?php

namespace Refit\Discovery\ValueObjects;

final readonly class GitInfo
{
    public function __construct(
        public bool $isRepo,
        public bool $dirty,
        public int $totalCommits,
        public int $aiAssistedCommits,
        public int $largeCommits,
    ) {}
}
