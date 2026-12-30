<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;

class PlanCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:plan
        {--path= : Application root}
        {--format=console : console or json}';

    protected $description = 'Produce the sequenced repair plan for the audited findings';

    public function handle(): int
    {
        $runner = $this->runnerFor($this->option('path'));
        $audit = $runner->audit();
        $plan = $runner->plan($audit);

        $rendered = $runner->report($audit, (string) $this->option('format'), $plan);
        $this->output->write($rendered);

        return self::SUCCESS;
    }
}
