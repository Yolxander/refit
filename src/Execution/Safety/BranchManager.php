<?php

namespace Refit\Execution\Safety;

use Refit\Support\ProcessRunner;

final class BranchManager
{
    public function __construct(private ProcessRunner $process = new ProcessRunner) {}

    public function create(string $appPath, string $prefix, string $slug): ?string
    {
        $branch = $prefix.$slug;
        $result = $this->process->run(['git', 'checkout', '-b', $branch], $appPath);

        return $result->successful() ? $branch : null;
    }

    public function current(string $appPath): string
    {
        return trim($this->process->run(['git', 'branch', '--show-current'], $appPath)->output);
    }

    /**
     * Revert the working tree back to HEAD, scoped to the declared file
     * scope of the step plus any untracked files it created.
     *
     * @param  array<int, string>  $declaredFiles
     */
    public function revert(string $appPath, array $declaredFiles): void
    {
        if ($declaredFiles !== []) {
            $this->process->run(array_merge(['git', 'restore', '--worktree', '--staged', '--'], $declaredFiles), $appPath);
            $this->process->run(array_merge(['git', 'clean', '-fd', '--'], $declaredFiles), $appPath);

            return;
        }

        $this->process->run(['git', 'restore', '--worktree', '--staged', '.'], $appPath);
        $this->process->run(['git', 'clean', '-fd'], $appPath);
    }

    public function diff(string $appPath): string
    {
        $staged = $this->process->run(['git', 'diff', 'HEAD'], $appPath)->output;
        $untracked = $this->process->run(['git', 'ls-files', '--others', '--exclude-standard'], $appPath)->output;

        return $staged.($untracked !== '' ? "\n# untracked: ".$untracked : '');
    }
}
