<?php

return [
    /*
    | Paths scanned during audit, relative to the application root.
    */
    'paths' => [
        'scan' => ['app', 'routes', 'database', 'resources/views'],
        'exclude' => ['vendor', 'node_modules', 'storage', 'bootstrap/cache'],
    ],

    /*
    | Rule toggles and severity overrides, keyed by rule key.
    */
    'rules' => [
        'disabled' => [],
        'severity_overrides' => [
            // 'security.mass-assignment' => 'critical',
        ],
    ],

    /*
    | Safety guardrails enforced during `refit:fix`.
    */
    'safety' => [
        'protected_paths' => ['.env', 'config/', 'database/migrations'],
        'require_clean_tree' => true,
        'branch_prefix' => 'refit/',
        'max_files_per_step' => 15,
    ],

    /*
    | Verification suite run after every fix and by `refit:verify`.
    */
    'verify' => [
        'test_command' => 'php artisan test',
        'timeout' => 600,
        'checks' => ['tests', 'larastan', 'pint', 'composer-audit', 'routes', 'migrations'],
        'per_category' => [
            'database' => ['migrations', 'tests'],
            'security' => ['tests', 'larastan'],
        ],
    ],

    /*
    | Rule thresholds.
    */
    'thresholds' => [
        'fat_controller_loc' => 200,
        'fat_controller_methods' => 10,
    ],

    /*
    | Optional agent driver for judgment repairs. Off by default: the
    | deterministic path should deliver most of the value on its own.
    */
    'baseline' => [
        'enabled' => true,           // suppress findings recorded in .refit/baseline.json
    ],

    'agent' => [
        'enabled' => env('REFIT_AGENT_ENABLED', false),
        'driver' => env('REFIT_AGENT_DRIVER', 'null'),
        'binary' => env('REFIT_AGENT_BINARY', 'claude'),
        'max_files_per_step' => 8,
    ],

    /*
    | Report output.
    */
    'report' => [
        'output_dir' => '.refit',
        'formats' => ['console', 'json'],
        'client_name' => null,
    ],
];
