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
class ListRefunds extends ShopTool
{
    protected string $name = 'list_refunds';

    protected string $description = 'List refunds, newest first. Filter by order, status, reason and creation date.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer(),
            'status' => $schema->string()->enum(['pending', 'approved', 'rejected']),
            'reason' => $schema->string()->enum(ShopSchema::REFUND_REASONS),
            'created_from' => $schema->string()->format('date')->description('Only refunds created on or after this day (UTC).'),
            'created_to' => $schema->string()->format('date')->description('Only refunds created on or before this day (UTC).'),
            'cursor' => ShopSchema::cursor($schema),
            'limit' => $schema->integer()->min(1)->max(50)->default(20)->description('Records per page.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(ShopSchema::refund($schema)))->required(),
            'next_cursor' => ShopSchema::nextCursor($schema),
        ];
    }

    protected function rules(): array
    {
        return [
            'order_id' => ['integer:strict'],
            'status' => ['string', 'in:pending,approved,rejected'],
            'reason' => ['string', ...ShopSchema::in(ShopSchema::REFUND_REASONS)],
            'created_from' => ['string', 'date_format:Y-m-d'],
            'created_to' => ['string', 'date_format:Y-m-d'],
            'cursor' => ['string'],
            'limit' => ['integer:strict', 'min:1', 'max:50'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        ShopData::checkDates($input['created_from'] ?? null, $input['created_to'] ?? null, 'created_from', 'created_to');

        if (isset($input['order_id'])) {
            $shop->order($input['order_id']);
        }

        $rows = array_filter($shop->db['refunds'], fn (array $refund): bool => (! isset($input['order_id']) || $refund['order_id'] === $input['order_id'])
            && (! isset($input['status']) || $refund['status'] === $input['status'])
            && (! isset($input['reason']) || $refund['reason'] === $input['reason'])
            && ShopData::inRange($refund['created_at'], $input['created_from'] ?? null, $input['created_to'] ?? null));

        return Response::structured(ShopData::cursorPage(ShopData::newestFirst(array_values($rows), 'created_at'), $input, 20));
    }
}
