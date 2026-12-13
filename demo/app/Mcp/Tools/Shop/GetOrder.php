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
class GetOrder extends ShopTool
{
    protected string $name = 'get_order';

    protected string $description = 'Get one order by id, with its refund totals. Line items are not included: use list_order_items.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            ...ShopSchema::order($schema),
            'refunded_cents' => $schema->integer()->description('Sum of approved refunds.')->required(),
            'refundable_cents' => $schema->integer()->description('Amount that can still be refunded: total minus approved and pending refunds. 0 for cancelled orders.')->required(),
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
        $order = $shop->order($input['order_id']);

        return Response::structured([...$order, ...$shop->refundTotals($order)]);
    }
}
