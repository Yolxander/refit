<?php

namespace Refit\Execution\Safety;

use Refit\Support\ProcessRunner;

final readonly class GuardResult
{
    public function __construct(
        public bool $ok,
        public string $message,
        public bool $isRepo = true,
    ) {}
}

/**
 * Refuses to run fixes on a dirty or non-git tree. You cannot revert
 * cleanly if the tree was already a mess.
 */
final class WorkingTreeGuard
{
    public function __construct(private ProcessRunner $process = new ProcessRunner) {}

    public function check(string $appPath, bool $allowDirty, string $artifactDir = '.refit'): GuardResult
    {
        $isRepo = $this->process->run(['git', 'rev-parse', '--is-inside-work-tree'], $appPath)->successful();

        if (! $isRepo) {
            return new GuardResult(
                ok: false,
                message: 'Not a git repository — fixes need a revert path. Initialise git or pass --no-git to acknowledge the risk.',
                isRepo: false,
            );
        }

        // .refit/ artifacts are written by the audit itself — not user dirt
        $dirty = trim($this->process->run(
            ['git', 'status', '--porcelain', '--', '.', ':!'.$artifactDir], $appPath,
        )->output) !== '';

        if ($dirty && ! $allowDirty) {
            return new GuardResult(
                ok: false,
                message: 'Working tree is dirty. Commit or stash first, or pass --allow-dirty.',
            );
        }

        return new GuardResult(ok: true, message: 'ok');
    }
}
