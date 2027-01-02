<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;
use Refit\Console\Wizard\ConsoleIO;
use Refit\Console\Wizard\GuidedFlow;
use Refit\Console\Wizard\PromptsIO;

class RefitCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit
        {--path= : Application root (defaults to the current app)}';

    protected $description = 'Interactive guided rescue session — findings, plan, fixes, and reports in one flow';

    public function handle(): int
    {
        $runner = $this->runnerFor($this->option('path'));

        $io = PromptsIO::supported()
            ? new PromptsIO
            : new ConsoleIO($this->input, $this->output);

        // Non-interactive terminals (CI, pipes) get the compact summary and
        // pointers to the scriptable commands. Checking only input interactivity
        // is not enough: a piped stdin leaves the flag on but EOFs every prompt,
        // which would spin the menu loop forever.
        if (! $this->input->isInteractive() || ! $this->stdinIsTty()) {
            $flow = new GuidedFlow($runner, $io, $this->output);
            $flow->printSummary($runner->audit());
            $this->components->info('Run without a pipe for the interactive session, or use refit:audit / refit:plan / refit:fix / refit:report directly.');

            return self::SUCCESS;
        }

        return (new GuidedFlow($runner, $io, $this->output))->run();
    }

    private function stdinIsTty(): bool
    {
        if (! function_exists('stream_isatty')) {
            return true; // cannot tell — assume a terminal is present
        }

        return defined('STDIN') && @stream_isatty(STDIN);
    }
}
