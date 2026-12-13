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
class ListOrders extends ShopTool
{
    protected string $name = 'list_orders';

    protected string $description = 'List orders, newest first. Filter by status, customer and placement date. Line items are not included: use list_order_items.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(ShopSchema::ORDER_STATUSES)->description('Only orders with this status.'),
            'customer_id' => $schema->integer()->description('Only orders of this customer.'),
            'placed_from' => $schema->string()->format('date')->description('Only orders placed on or after this day (UTC).'),
            'placed_to' => $schema->string()->format('date')->description('Only orders placed on or before this day (UTC).'),
            'coupon_code' => $schema->string()->description('Only orders that used this coupon code.'),
            'cursor' => ShopSchema::cursor($schema),
            'limit' => $schema->integer()->min(1)->max(50)->default(20)->description('Records per page.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(ShopSchema::order($schema)))->required(),
            'next_cursor' => ShopSchema::nextCursor($schema),
        ];
    }

    protected function rules(): array
    {
        return [
            'status' => ['string', ...ShopSchema::in(ShopSchema::ORDER_STATUSES)],
            'customer_id' => ['integer:strict'],
            'placed_from' => ['string', 'date_format:Y-m-d'],
            'placed_to' => ['string', 'date_format:Y-m-d'],
            'coupon_code' => ['string'],
            'cursor' => ['string'],
            'limit' => ['integer:strict', 'min:1', 'max:50'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        ShopData::checkDates($input['placed_from'] ?? null, $input['placed_to'] ?? null, 'placed_from', 'placed_to');

        if (isset($input['customer_id'])) {
            $shop->customer($input['customer_id']);
        }

        $code = isset($input['coupon_code']) ? mb_strtoupper($input['coupon_code']) : null;

        $rows = array_filter($shop->db['orders'], fn (array $order): bool => (! isset($input['status']) || $order['status'] === $input['status'])
            && (! isset($input['customer_id']) || $order['customer_id'] === $input['customer_id'])
            && ($code === null || $order['coupon_code'] === $code)
            && ShopData::inRange($order['placed_at'], $input['placed_from'] ?? null, $input['placed_to'] ?? null));

        return Response::structured(ShopData::cursorPage(ShopData::newestFirst(array_values($rows), 'placed_at'), $input, 20));
    }
}
