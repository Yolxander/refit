<?php

namespace Refit\Verification;

/**
 * Runs the verification suite — the same Check objects that establish
 * the audit baseline re-run after every fix to prove nothing regressed.
 */
final class Verifier
{
    public function __construct(private CheckRegistry $registry) {}

    /**
     * @param  array<int, string>|null  $only  limit to these check keys
     */
    public function run(VerificationContext $context, ?array $only = null): VerificationResult
    {
        $checks = $only !== null
            ? $this->registry->only($only)
            : ($this->registry->only($context->config['verify']['checks'] ?? []) ?: $this->registry->all());

        $results = [];
        foreach ($checks as $check) {
            try {
                $results[] = $check->run($context);
            } catch (\Throwable $e) {
                $results[] = new CheckResult(
                    check: $check->key(),
                    passed: false,
                    blocking: false,
                    output: 'Check errored: '.$e->getMessage(),
                );
            }
        }

        return new VerificationResult($results);
    }
}
