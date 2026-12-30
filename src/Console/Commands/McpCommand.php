<?php

namespace Refit\Console\Commands;

use Illuminate\Console\Command;
use Refit\Ai\Mcp\RescueServer;
use Refit\Console\Concerns\BuildsRunner;

class McpCommand extends Command
{
    use BuildsRunner;

    protected $signature = 'refit:mcp {--path= : Application root}';

    protected $description = 'Run the refit MCP stdio server (tools: refit_audit, refit_plan, refit_verify)';

    public function handle(): int
    {
        $server = new RescueServer($this->runnerFor($this->option('path')));

        return $server->serve();
    }
}
