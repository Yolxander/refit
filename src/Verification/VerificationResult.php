<?php

namespace Refit\Verification;

final class VerificationResult
{
    /** @param  array<int, CheckResult>  $results */
    public function __construct(public readonly array $results) {}

    public function passed(): bool
    {
        foreach ($this->results as $result) {
            if ($result->blocking && ! $result->passed) {
                return false;
            }
        }

        return true;
    }

    public function failed(): array
    {
        return array_values(array_filter($this->results, fn (CheckResult $r) => ! $r->passed));
    }

    public function toArray(): array
    {
        // keyed by check name so a recorded baseline can be compared
        // against future runs check-by-check
        $checks = [];
        foreach ($this->results as $result) {
            $checks[$result->check] = $result->toArray();
        }

        return [
            'passed' => $this->passed(),
            'checks' => $checks,
        ];
    }
}
