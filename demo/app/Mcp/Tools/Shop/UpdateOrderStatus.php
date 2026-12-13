<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop;

use App\Mcp\Tools\Shop\Concerns\StaffOnly;
use App\Shop\ShopData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent]
#[IsOpenWorld(false)]
class UpdateOrderStatus extends ShopTool
{
    use StaffOnly;

    protected const NEXT = ['pending' => ['paid', 'cancelled'], 'paid' => ['shipped', 'cancelled'], 'shipped' => ['delivered']];

    protected string $name = 'update_order_status';

    protected string $description = 'Move an order to the next status. Allowed changes: pending -> paid or cancelled, paid -> shipped or cancelled, shipped -> delivered. Returns the updated order.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
            'status' => $schema->string()->enum(['paid', 'shipped', 'delivered', 'cancelled'])->required(),
            'note' => $schema->string()->max(500),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ShopSchema::order($schema);
    }

    protected function rules(): array
    {
        return [
            'order_id' => ['required', 'integer:strict'],
            'status' => ['required', 'string', 'in:paid,shipped,delivered,cancelled'],
            'note' => ['string', 'max:500'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $order = $shop->order($input['order_id']);
        $allowed = self::NEXT[$order['status']] ?? [];

        if (! in_array($input['status'], $allowed, true)) {
            $options = $allowed === [] ? 'No change is allowed from this status.' : 'Allowed: '.implode(', ', $allowed).'.';

            throw new RuntimeException("Cannot change order {$order['id']} from \"{$order['status']}\" to \"{$input['status']}\". {$options}");
        }

        $at = $shop->now();
        $shop->db['order_events'][] = ['order_id' => $order['id'], 'type' => 'status_changed', 'from' => $order['status'], 'to' => $input['status'], 'note' => $input['note'] ?? null, 'at' => $at];

        foreach ($shop->db['orders'] as $index => $row) {
            if ($row['id'] === $order['id']) {
                $shop->db['orders'][$index] = $order = [...$row, 'status' => $input['status'], 'updated_at' => $at];
            }
        }

        return Response::structured($order);
    }
}
