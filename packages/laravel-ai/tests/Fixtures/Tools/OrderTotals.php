<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * A laravel/mcp server tool with an output schema.
 */
class OrderTotals extends Tool
{
    protected string $name = 'order-totals';

    protected string $description = 'Sum the totals of the given orders.';

    public function handle(Request $request): ResponseFactory|Response
    {
        $ids = $request->get('order_ids', []);

        if ($ids === []) {
            return Response::error('Give at least one order id.');
        }

        return Response::structured(['count' => count($ids), 'sum' => array_sum($ids) * 10]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_ids' => $schema->array()->items($schema->integer())->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'count' => $schema->integer()->required(),
            'sum' => $schema->integer()->description('Sum in cents.')->required(),
        ];
    }
}
