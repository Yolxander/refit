<?php

use Refit\Ai\Mcp\RescueServer;
use Refit\Refit;

/**
 * Drives the MCP stdio server through in-memory streams.
 */
function mcp_roundtrip(array $requests): array
{
    $input = fopen('php://memory', 'r+');
    $output = fopen('php://memory', 'r+');

    foreach ($requests as $request) {
        fwrite($input, json_encode($request)."\n");
    }
    rewind($input);

    $runner = Refit::runner(fixture_path('sloppy-app'), refit_config());
    (new RescueServer($runner, $input, $output))->serve();

    rewind($output);
    $responses = [];
    while (($line = fgets($output)) !== false) {
        $responses[] = json_decode(trim($line), true);
    }

    return $responses;
}

it('answers initialize and tools/list', function () {
    $responses = mcp_roundtrip([
        ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'],
        ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
    ]);

    expect($responses[0]['result']['serverInfo']['name'])->toBe('refit');

    $tools = array_column($responses[1]['result']['tools'], 'name');
    expect($tools)->toContain('refit_audit', 'refit_plan', 'refit_verify');
});

it('runs refit_audit through tools/call', function () {
    $responses = mcp_roundtrip([
        ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'refit_audit',
            'arguments' => ['path' => fixture_path('sloppy-app')],
        ]],
    ]);

    $payload = json_decode($responses[0]['result']['content'][0]['text'], true);

    expect($payload['total_findings'])->toBeGreaterThan(5)
        ->and($payload['findings'][0])->toHaveKey('rule');
});

afterEach(fn () => @exec('rm -rf '.escapeshellarg(fixture_path('sloppy-app').'/.refit')));
