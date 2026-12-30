<?php

namespace Refit\Discovery\Collectors;

use Refit\Discovery\AppInventory;
use Refit\Discovery\Collector;
use Refit\Discovery\InventoryContext;
use Refit\Discovery\ValueObjects\GitInfo;

/**
 * Git history signals: AI-assisted commit trailers and large generated
 * commits help identify where the slop landed.
 */
final class GitCollector implements Collector
{
    private const AI_TRAILERS = '(claude|copilot|cursor|codex|devin|gpt|chatgpt|openai|anthropic|codeium|windsurf|aider)';

    public function key(): string
    {
        return 'git';
    }

    public function collect(AppInventory $inventory, InventoryContext $context): void
    {
        $path = $context->appPath;
        $process = $context->process;

        $isRepo = $process->run(['git', 'rev-parse', '--is-inside-work-tree'], $path)->successful();
        if (! $isRepo) {
            $inventory->git = new GitInfo(false, false, 0, 0, 0);

            return;
        }

        $dirty = trim($process->run(['git', 'status', '--porcelain'], $path)->output) !== '';
        $count = (int) trim($process->run(['git', 'rev-list', '--count', 'HEAD'], $path)->output ?: '0');

        $log = $process->run(['git', 'log', '-n', '300', '--format=%B%x00'], $path)->output;
        $aiCommits = 0;
        foreach (array_filter(explode("\0", $log)) as $message) {
            if (preg_match('/'.self::AI_TRAILERS.'/i', $message)) {
                $aiCommits++;
            }
        }

        $stats = $process->run(['git', 'log', '-n', '50', '--shortstat', '--format=%x00'], $path)->output;
        $large = (int) preg_match_all('/\b(1[0-9]|[2-9][0-9]|[0-9]{3,}) files? changed/', $stats);

        $inventory->git = new GitInfo(
            isRepo: true,
            dirty: $dirty,
            totalCommits: $count,
            aiAssistedCommits: $aiCommits,
            largeCommits: $large,
        );
    }
}
