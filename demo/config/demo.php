<?php

declare(strict_types=1);

/*
| Demo tooling only. A real app does not need this file.
*/

return [

    // The demo routes /mcp/corpus and /mcp/faults*, the demo runner names and
    // the demo commands. Off by default: /mcp/corpus acts as an admin with no
    // sign-in. Never on in production (App\Demo\Tooling).
    'tooling' => filter_var(env('DEMO_TOOLING', false), FILTER_VALIDATE_BOOLEAN),

    // The demo commands set this for the `php artisan serve` that they start:
    // each run appends its runner name and stats to this file as one JSON line.
    'run_log' => env('DEMO_CODEMODE_RUN_LOG') ?: null,

    // node 26.13 for the reference harness of the contract (codemode:matrix).
    'node' => env('DEMO_NODE', 'node'),

    // The shop programs of the corpus: the copy in the tests of codemode/laravel-mcp.
    'corpus' => env('DEMO_CORPUS', dirname(__DIR__, 2).'/packages/laravel-mcp/tests/Fixtures/shop'),

];
