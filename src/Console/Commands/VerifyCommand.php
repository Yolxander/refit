<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;

class VerifyCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:verify
        {--path= : Application root}
        {--only= : Comma-separated check keys}
        {--save-baseline : Record results as the baseline for future fixes}';

    protected $description = 'Run the verification suite against the application';

    public function handle(): int
    {
        $runner = $this->runnerFor($this->option('path'));
        $only = $this->option('only') ? explode(',', (string) $this->option('only')) : null;

        $result = $runner->verify($only, (bool) $this->option('save-baseline'));

        $rows = [];
        foreach ($result->results as $check) {
            $rows[] = [
                $check->check,
                ! $check->available ? 'n/a' : ($check->passed ? 'pass' : 'FAIL'),
                $check->blocking ? 'yes' : 'no',
                mb_strimwidth(trim($check->output), 0, 70, '…'),
            ];
        }

        $this->table(['Check', 'Result', 'Blocking', 'Output'], $rows);

        if ($this->option('save-baseline')) {
            $this->components->info('Baseline saved to .refit/verification.json');
        }

        return $result->passed() ? self::SUCCESS : self::FAILURE;
    }
}
