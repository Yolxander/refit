<?php

namespace Refit\Support;

use Symfony\Component\Process\Process;

final readonly class ProcessResult
{
    public function __construct(
        public int $exitCode,
        public string $output,
        public string $errorOutput,
        public float $duration,
    ) {}

    public function successful(): bool
    {
        return $this->exitCode === 0;
    }
}

final class ProcessRunner
{
    public function __construct(private int $timeout = 120) {}

    /**
     * @param  array<int, string>|string  $command
     * @param  array<string, string|false>|null  $env  overrides; a false value unsets the variable in the child
     */
    public function run(array|string $command, string $cwd, ?array $env = null): ProcessResult
    {
        $start = microtime(true);

        try {
            $process = is_array($command)
                ? new Process($command, $cwd, $env, null, $this->timeout)
                : Process::fromShellCommandline($command, $cwd, $env, null, $this->timeout);

            $process->run();

            return new ProcessResult(
                exitCode: $process->getExitCode() ?? 1,
                output: $process->getOutput(),
                errorOutput: $process->getErrorOutput(),
                duration: microtime(true) - $start,
            );
        } catch (\Throwable $e) {
            return new ProcessResult(
                exitCode: 1,
                output: '',
                errorOutput: $e->getMessage(),
                duration: microtime(true) - $start,
            );
        }
    }

    public function binaryExists(string $binary, string $cwd): bool
    {
        return is_file($cwd.'/'.$binary) || is_file($binary);
    }
}
