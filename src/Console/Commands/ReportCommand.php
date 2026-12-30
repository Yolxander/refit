<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;
use Refit\Refit;

class ReportCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:report
        {--path= : Application root}
        {--format=markdown : markdown, json, sarif, or console}
        {--client= : Client name for the report header}
        {--output= : Write to a file instead of .refit/report.*}';

    protected $description = 'Render a client-ready rescue report';

    public function handle(): int
    {
        $override = ($client = $this->option('client'))
            ? array_replace_recursive(config('refit', Refit::defaultConfig()), ['report' => ['client_name' => $client]])
            : null;

        $runner = $this->runnerFor($this->option('path'), $override);

        $audit = $runner->audit();
        $plan = $runner->plan($audit);
        $format = (string) $this->option('format');

        $rendered = $runner->report($audit, $format, $plan);

        if ($output = $this->option('output')) {
            file_put_contents($output, $rendered);
            $this->components->info("Report written to {$output}");
        } else {
            $ext = ['json' => 'json', 'markdown' => 'md', 'sarif' => 'sarif'][$format] ?? 'txt';
            $path = $runner->artifacts()->write('report.'.$ext, $rendered);
            $this->components->info("Report written to {$path}");
        }

        return self::SUCCESS;
    }
}
