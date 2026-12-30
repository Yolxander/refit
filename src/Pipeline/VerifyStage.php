<?php

namespace Refit\Pipeline;

use Refit\Support\ArtifactStore;
use Refit\Support\ProcessRunner;
use Refit\Verification\VerificationContext;
use Refit\Verification\VerificationResult;
use Refit\Verification\Verifier;

final class VerifyStage
{
    public function __construct(private Verifier $verifier) {}

    public function run(
        string $appPath,
        array $config,
        ?array $only = null,
        ?ArtifactStore $artifacts = null,
        bool $saveBaseline = false,
    ): VerificationResult {
        $result = $this->verifier->run(
            new VerificationContext($appPath, $config, new ProcessRunner((int) ($config['verify']['timeout'] ?? 600)), $artifacts?->readJson('verification.json')),
            $only,
        );

        if ($saveBaseline) {
            $artifacts?->write('verification.json', json_encode($result->toArray(), JSON_PRETTY_PRINT));
        }

        return $result;
    }
}
