<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop;

use App\Shop\ShopData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly]
#[IsOpenWorld(false)]
class GetCouponReport extends ShopTool
{
    protected string $name = 'get_coupon_report';

    protected string $description = 'Get the redemption report of one coupon code: its validity window, each order that used it, and totals. Returns JSON. Money values in this report are decimal strings in USD, for example "12.50".';

    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->description('Coupon code. Case-insensitive.')->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'code' => ['required', 'string'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $coupon = $shop->find('coupons', 'code', mb_strtoupper($input['code'])) ?? throw new RuntimeException("Coupon \"{$input['code']}\" not found.");

        $used = array_values(array_filter($shop->db['orders'], fn (array $order): bool => $order['coupon_code'] === $coupon['code'] && $order['status'] !== 'cancelled'));

        usort($used, fn (array $a, array $b): int => strcmp($a['placed_at'], $b['placed_at']) < 0 ? -1 : 1);

        $sum = fn (string $key): string => ShopData::money(array_sum(array_column($used, $key)));

        return Response::text((string) json_encode([
            'coupon' => $coupon['code'],
            'rule' => $coupon['kind'] === 'percent' ? "{$coupon['value']}% off" : '$'.ShopData::money($coupon['value']).' off',
            'valid' => ['from' => $coupon['starts_at'], 'until' => $coupon['expires_at']],
            'redemptions' => array_map(fn (array $order): array => [
                'order' => $order['number'],
                'customer' => $order['customer_id'],
                'date' => substr($order['placed_at'], 0, 10),
                'discount' => ShopData::money($order['discount_cents']),
                'order_total' => ShopData::money($order['total_cents']),
            ], $used),
            'totals' => ['count' => count($used), 'discount_given' => $sum('discount_cents'), 'revenue' => $sum('total_cents')],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
