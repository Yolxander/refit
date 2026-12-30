<?php

namespace Refit\Ai;

use Refit\Execution\FixContext;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;

/**
 * Shells out to an agent CLI (claude, codex, aider…) with the built
 * prompt and the declared files. The harness still validates and
 * verifies whatever the agent changed — the agent is a fixer, not a
 * trusted party.
 */
final class ProcessAgent implements AgentBridge
{
    public function __construct(
        private string $binary,
        private PromptBuilder $prompts = new PromptBuilder,
    ) {}

    public function repair(RepairStep $step, FixContext $context): FixResult
    {
        $files = [];
        foreach ($step->declaredFiles as $relative) {
            $path = $context->abs($relative);
            if (is_file($path)) {
                $files[$relative] = file_get_contents($path);
            }
        }

        $findings = $context->findings->filter(
            fn ($f) => in_array($f->id, $step->findingIds, true),
        );

        $prompt = $this->prompts->build($step, $findings, $files);
        $command = escapeshellarg($this->binary).' -p '.escapeshellarg($prompt);

        $result = $context->process->run($command, $context->appPath);

        return new FixResult(
            status: $result->successful() ? FixStatus::Applied : FixStatus::Failed,
            filesChanged: $step->declaredFiles,
            notes: [mb_substr($result->output ?: $result->errorOutput, 0, 500)],
        );
    }
}
