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
class GetOrderTimeline extends ShopTool
{
    protected const LABELS = [
        'placed' => 'placed', 'paid' => 'paid', 'shipped' => 'shipped', 'delivered' => 'delivered', 'cancelled' => 'cancelled',
        'refund_requested' => 'refund requested', 'refund_approved' => 'refund approved', 'refund_rejected' => 'refund rejected',
        'status_changed' => 'status changed',
    ];

    protected string $name = 'get_order_timeline';

    protected string $description = 'Get the history of one order as plain text, one event per line, oldest first: placement, payment, shipment (with carrier and tracking number), delivery, cancellation and refund events. Times are UTC.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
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
        $lines = ["Order {$order['number']} (id {$order['id']}), customer {$order['customer_id']}. Times are UTC."];

        foreach ($shop->where('order_events', 'order_id', $order['id']) as $event) {
            $when = str_replace('T', ' ', substr($event['at'], 0, 16));
            $lines[] = rtrim($when.'  '.str_pad(self::LABELS[$event['type']], 16).' '.$this->detail($event, $order));
        }

        return Response::text(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $order
     */
    protected function detail(array $event, array $order): string
    {
        return match ($event['type']) {
            'placed' => 'total $'.ShopData::money($order['total_cents']).", {$order['item_count']} unit(s)".($order['coupon_code'] ? ", coupon {$order['coupon_code']}" : ''),
            'paid' => "card ending {$event['card_last4']}",
            'shipped' => "carrier {$event['carrier']}, tracking {$event['tracking']}",
            'cancelled' => "reason: {$event['reason']}",
            'refund_requested' => "refund #{$event['refund_id']}, \$".ShopData::money($event['amount_cents']).", reason {$event['reason']}",
            'refund_approved', 'refund_rejected' => "refund #{$event['refund_id']}",
            'status_changed' => "{$event['from']} -> {$event['to']}".($event['note'] ?? null ? " ({$event['note']})" : ''),
            default => '',
        };
    }
}
