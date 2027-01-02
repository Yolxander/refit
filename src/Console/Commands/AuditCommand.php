<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Console\Concerns\BuildsRunner;
use Refit\Refit;

class AuditCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:audit
        {--path= : Application root (defaults to the current app)}
        {--format=console : console, json, markdown, or sarif}
        {--save : Also write the report into .refit/}
        {--save-baseline : Accept all current findings — future audits only show new ones}
        {--no-baseline : Ignore the recorded baseline for this run}';

    protected $description = 'Audit a Laravel application for AI-generated code problems';

    public function handle(): int
    {
        $override = $this->option('no-baseline')
            ? array_replace_recursive(Refit::defaultConfig(), config('refit', []), ['baseline' => ['enabled' => false]])
            : null;

        $runner = $this->runnerFor($this->option('path'), $override);
        $audit = $runner->audit();

        if ($this->option('save-baseline')) {
            // merge with the existing baseline: accepted findings are
            // suppressed from this audit, but must stay accepted
            $existing = $runner->artifacts()->readJson('baseline.json')['finding_keys'] ?? [];
            $keys = array_values(array_unique(array_merge(
                $existing,
                $audit->findings->map->baselineKey()->values()->all(),
            )));
            $path = $runner->artifacts()->write('baseline.json', json_encode([
                'generated_at' => date('c'),
                'finding_keys' => $keys,
            ], JSON_PRETTY_PRINT));
            $this->components->info(sprintf('Baseline saved to %s — %d findings accepted.', $path, count($keys)));
        }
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
