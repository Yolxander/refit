<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;

class AuditCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:audit
        {--path= : Application root (defaults to the current app)}
        {--format=console : console, json, markdown, or sarif}
        {--save : Also write the report into .refit/}';

    protected $description = 'Audit a Laravel application for AI-generated code problems';

    public function handle(): int
    {
        $runner = $this->runnerFor($this->option('path'));
        $audit = $runner->audit();
        $format = (string) $this->option('format');

        $rendered = $runner->report($audit, $format);
        $format === 'console' ? $this->output->write($rendered) : $this->line($rendered);

        if ($this->option('save')) {
            $ext = ['json' => 'json', 'markdown' => 'md', 'sarif' => 'sarif'][$format] ?? 'txt';
            $path = $runner->artifacts()->write('report.'.$ext, $rendered);
            $this->components->info("Report written to {$path}");
        }

        return self::SUCCESS;
    }
}
