<?php

namespace Refit\Verification;

final class CheckRegistry
{
    /** @var array<string, Check> */
    private array $checks = [];

    /** @param  iterable<int, Check>  $checks */
    public function __construct(iterable $checks)
    {
        foreach ($checks as $check) {
            $this->checks[$check->key()] = $check;
        }
    }

    /** @param  array<int, string>  $keys */
    public function only(array $keys): array
    {
        return array_values(array_intersect_key($this->checks, array_flip($keys)));
    }

    public function all(): array
    {
        return array_values($this->checks);
    }
}
