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
class ListCoupons extends ShopTool
{
    protected string $name = 'list_coupons';

    protected string $description = 'List coupon codes with their rules and redemption counts, sorted by code.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'active' => $schema->boolean()->description('True for coupons that can be used now, false for the others.'),
            'page' => $schema->integer()->min(1)->default(1),
            'per_page' => $schema->integer()->min(1)->max(50)->default(20),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object([
                'code' => $schema->string()->required(),
                'kind' => $schema->string()->enum(['percent', 'fixed'])->required(),
                'value' => $schema->integer()->description('Percent off (kind "percent") or cents off (kind "fixed").')->required(),
                'active' => $schema->boolean()->required(),
                'starts_at' => $schema->string()->format('date')->required(),
                'expires_at' => $schema->string()->format('date')->nullable()->description('Last valid day. Null means no end date.')->required(),
                'max_redemptions' => $schema->integer()->nullable()->required(),
                'times_redeemed' => $schema->integer()->required(),
                'min_subtotal_cents' => $schema->integer()->required(),
            ]))->required(),
            'meta' => $schema->object(ShopSchema::pageMeta($schema))->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'active' => ['boolean:strict'],
            'page' => ['integer:strict', 'min:1'],
            'per_page' => ['integer:strict', 'min:1', 'max:50'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $coupons = array_values(array_filter($shop->db['coupons'], fn (array $coupon): bool => ! isset($input['active']) || $coupon['active'] === $input['active']));

        usort($coupons, fn (array $a, array $b): int => strcmp($a['code'], $b['code']) < 0 ? -1 : 1);

        $coupons = array_map(fn (array $coupon): array => [...$coupon, 'times_redeemed' => count(array_filter(
            $shop->db['orders'],
            fn (array $order): bool => $order['coupon_code'] === $coupon['code'] && $order['status'] !== 'cancelled',
        ))], $coupons);

        return Response::structured(ShopData::pagePage($coupons, $input, 20));
    }
}
