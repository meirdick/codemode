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
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class CreateRefund extends ShopTool
{
    use StaffOnly;

    protected string $name = 'create_refund';

    protected string $description = 'Create a refund request for an order. The refund starts as "pending". The order must be paid, shipped or delivered, and the amount must not be more than the order\'s refundable_cents.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
            'amount_cents' => $schema->integer()->min(1)->required(),
            'reason' => $schema->string()->enum(ShopSchema::REFUND_REASONS)->required(),
            'note' => $schema->string()->max(500)->description('Internal note for the support team.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'refund' => $schema->object(ShopSchema::refund($schema))->required(),
            'order_refundable_cents' => $schema->integer()->description('Amount of the order that can still be refunded after this refund.')->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'order_id' => ['required', 'integer:strict'],
            'amount_cents' => ['required', 'integer:strict', 'min:1'],
            'reason' => ['required', 'string', ...ShopSchema::in(ShopSchema::REFUND_REASONS)],
            'note' => ['string', 'max:500'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $order = $shop->order($input['order_id']);

        if (! in_array($order['status'], ['paid', 'shipped', 'delivered'], true)) {
            throw new RuntimeException("Order {$order['id']} has status \"{$order['status']}\". Only paid, shipped or delivered orders can be refunded.");
        }

        $refundable = $shop->refundTotals($order)['refundable_cents'];

        if ($input['amount_cents'] > $refundable) {
            throw new RuntimeException("Amount {$input['amount_cents']} is more than the refundable amount of order {$order['id']} ({$refundable} cents).");
        }

        $refund = [
            'id' => max(0, ...array_column($shop->db['refunds'], 'id')) + 1,
            'order_id' => $order['id'],
            'amount_cents' => $input['amount_cents'],
            'reason' => $input['reason'],
            'status' => 'pending',
            'created_at' => $shop->now(),
            'note' => $input['note'] ?? null,
        ];

        $shop->db['refunds'][] = $refund;
        $shop->db['order_events'][] = ['order_id' => $order['id'], 'type' => 'refund_requested', 'refund_id' => $refund['id'], 'amount_cents' => $refund['amount_cents'], 'reason' => $refund['reason'], 'at' => $refund['created_at']];

        return Response::structured(['refund' => $refund, 'order_refundable_cents' => $refundable - $input['amount_cents']]);
    }
}
