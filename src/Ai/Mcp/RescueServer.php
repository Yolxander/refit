<?php

namespace Refit\Ai\Mcp;

use Refit\Pipeline\RescueRunner;

/**
 * Minimal MCP stdio server (JSON-RPC 2.0). Exposes the audit, plan, and
 * verify stages as tools so Claude Code, Cursor, and other agents can
 * drive the harness without a bespoke integration.
 */
final class RescueServer
{
    public const PROTOCOL_VERSION = '2024-11-05';

    public function __construct(
        private RescueRunner $runner,
        private $input = null,
        private $output = null,
    ) {
        $this->input ??= fopen('php://stdin', 'r');
        $this->output ??= fopen('php://stdout', 'w');
    }

    public function serve(): int
    {
        while (($line = fgets($this->input)) !== false) {
            $request = json_decode(trim($line), true);
            if (! is_array($request) || ! isset($request['method'])) {
                continue;
            }

            $response = $this->dispatch($request);
            if ($response !== null && isset($request['id'])) {
                $response['id'] = $request['id'];
                fwrite($this->output, json_encode($response)."\n");
            }
        }

        return 0;
    }

    private function dispatch(array $request): ?array
    {
        return match ($request['method']) {
            'initialize' => $this->result([
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => ['tools' => new \stdClass],
                'serverInfo' => ['name' => 'refit', 'version' => '0.1.0'],
            ]),
            'notifications/initialized', 'initialized' => null,
            'tools/list' => $this->result(['tools' => $this->tools()]),
            'tools/call' => $this->callTool($request['params'] ?? []),
            'ping' => $this->result(new \stdClass),
            default => isset($request['id'])
                ? ['jsonrpc' => '2.0', 'error' => ['code' => -32601, 'message' => 'Method not found']]
                : null,
        };
    }

    private function tools(): array
    {
        $path = ['type' => 'string', 'description' => 'Absolute path to the Laravel application root'];

        return [
            [
                'name' => 'refit_audit',
                'description' => 'Audit a Laravel application for AI-generated code problems. Returns a normalized findings list.',
                'inputSchema' => ['type' => 'object', 'properties' => ['path' => $path]],
            ],
            [
                'name' => 'refit_plan',
                'description' => 'Produce the sequenced repair plan for a Laravel application.',
                'inputSchema' => ['type' => 'object', 'properties' => ['path' => $path]],
            ],
            [
                'name' => 'refit_verify',
                'description' => 'Run the verification suite (tests, static analysis, audit checks).',
                'inputSchema' => ['type' => 'object', 'properties' => ['path' => $path]],
            ],
        ];
    }

    private function callTool(array $params): array
    {
        $name = $params['name'] ?? '';
        $path = $params['arguments']['path'] ?? $this->runner->appPath;

        try {
            $payload = match ($name) {
                'refit_audit' => $this->runner->audit()->toArray(),
                'refit_plan' => $this->runner->plan()->toArray(),
                'refit_verify' => $this->runner->verify()->toArray(),
                default => throw new \InvalidArgumentException("Unknown tool: {$name}"),
            };

            return $this->result([
                'content' => [['type' => 'text', 'text' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)]],
            ]);
        } catch (\Throwable $e) {
            return $this->result([
                'content' => [['type' => 'text', 'text' => 'Error: '.$e->getMessage()]],
                'isError' => true,
            ]);
        }
    }

    private function result(mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'result' => $result];
    }
}
