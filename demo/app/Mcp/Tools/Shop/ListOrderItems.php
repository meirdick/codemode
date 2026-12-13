<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop;

use App\Shop\ShopData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsOpenWorld(false)]
class ListOrderItems extends ShopTool
{
    protected string $name = 'list_order_items';

    protected string $description = 'List the line items of one order.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
            'items' => $schema->array()->items($schema->object([
                'id' => $schema->integer()->required(),
                'order_id' => $schema->integer()->required(),
                'product_id' => $schema->integer()->required(),
                'sku' => $schema->string()->required(),
                'name' => $schema->string()->required(),
                'quantity' => $schema->integer()->required(),
                'unit_price_cents' => $schema->integer()->description('Price per unit when the order was placed.')->required(),
                'line_total_cents' => $schema->integer()->description('quantity * unit_price_cents.')->required(),
            ]))->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'order_id' => ['required', 'integer:strict'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $shop->order($input['order_id']);

        return Response::structured([
            'order_id' => $input['order_id'],
            'items' => $shop->where('order_items', 'order_id', $input['order_id']),
        ]);
    }
}
