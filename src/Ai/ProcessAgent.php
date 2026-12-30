<?php

namespace Refit\Ai;

use Refit\Execution\FixContext;
use Refit\Execution\FixResult;
use Refit\Execution\FixStatus;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Support\ProcessRunner;

/**
 * Shells out to an agent CLI (claude, codex, aider…) with the built
 * prompt. Afterwards the changed files are read back from git — never
 * from what the agent was merely allowed to touch. The harness still
 * validates and verifies the result: the agent is a fixer, not a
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

        $timeout = (int) ($context->config['agent']['timeout'] ?? 600);
        $process = new ProcessRunner($timeout);

        $result = $process->run($command, $context->appPath);

        if (! $result->successful()) {
            return new FixResult(
                status: FixStatus::Failed,
                notes: [mb_substr($result->errorOutput ?: $result->output, 0, 500)],
            );
        }

        $changed = $this->detectChanges($process, $context->appPath);

        return new FixResult(
            status: FixStatus::Applied,
            filesChanged: $changed !== [] ? $changed : $step->declaredFiles,
            notes: [mb_substr($result->output, 0, 500)],
        );
    }

    /**
     * What actually changed on disk, according to git. Falls back to the
     * declared scope outside a repository — patch validation is weaker
     * there either way.
     *
     * @return array<int, string>
     */
    private function detectChanges(ProcessRunner $process, string $appPath): array
    {
        if (! $process->run(['git', 'rev-parse', '--is-inside-work-tree'], $appPath)->successful()) {
            return [];
        }

        $output = $process->run(['git', 'status', '--porcelain', '--untracked-files=all'], $appPath)->output;
        $changed = [];

        foreach (explode("\n", $output) as $line) {
            // porcelain format: two status columns, a space, then the path
            if (! preg_match('/^(.{1,2}) (.+)$/', $line, $m) || trim($m[1]) === '') {
                continue;
            }

            $path = $m[2];
            if (str_contains($path, ' -> ')) {
                $path = substr($path, strpos($path, ' -> ') + 4);
            }
            $path = trim($path, ' "');

            // .refit/ artifacts are harness bookkeeping, not agent output
            if ($path !== '' && ! str_starts_with($path, '.refit/')) {
                $changed[] = $path;
            }
        }

        return array_values(array_unique($changed));
    }
}
