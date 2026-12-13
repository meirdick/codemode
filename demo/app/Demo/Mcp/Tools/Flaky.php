<?php

declare(strict_types=1);

namespace App\Demo\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * Demo tooling: shouldRegister() throws for a call with { boom: true }.
 * That is a fault of host code around the tool, not of the tool.
 */
class Flaky extends Tool
{
    protected string $name = 'flaky';

    protected string $description = 'Return "ran".';

    public function schema(JsonSchema $schema): array
    {
        return ['boom' => $schema->boolean()];
    }

    public function shouldRegister(Request $request): bool
    {
        if ($request->get('boom') === true) {
            throw new LogicException('The feature flag service is down.');
        }

        return true;
    }

    public function handle(): Response
    {
        return Response::text('ran');
    }
}
