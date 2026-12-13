<?php

declare(strict_types=1);

namespace App\Demo\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/** Demo tooling: waits, so that a fault can happen while a tool call is in flight. */
class Wait extends Tool
{
    protected string $name = 'wait';

    protected string $description = 'Wait for ms milliseconds (at most 5000) and return them.';

    public function schema(JsonSchema $schema): array
    {
        return ['ms' => $schema->integer()->min(0)->max(5000)->required()];
    }

    public function handle(Request $request): ResponseFactory
    {
        $ms = (int) $request->get('ms');
        usleep($ms * 1000);

        return Response::structured(['waited' => $ms]);
    }
}
