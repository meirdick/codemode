<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools\Shop;

use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Output schema parts that several shop tools share.
 */
class ShopSchema
{
    public const ORDER_STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled', 'refunded'];

    public const CATEGORIES = ['apparel', 'home', 'kitchen', 'outdoor', 'electronics', 'toys'];

    public const REFUND_REASONS = ['damaged', 'not_received', 'wrong_item', 'changed_mind', 'other'];

    /**
     * @return array<string, mixed>
     */
    public static function order(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'number' => $schema->string()->description('Display number, for example "SO-1042".')->required(),
            'customer_id' => $schema->integer()->required(),
            'status' => $schema->string()->enum(self::ORDER_STATUSES)->required(),
            'placed_at' => $schema->string()->format('date-time')->required(),
            'currency' => $schema->string()->description('ISO 4217 code. Always "USD".')->required(),
            'subtotal_cents' => $schema->integer()->description('Sum of line totals before discount.')->required(),
            'discount_cents' => $schema->integer()->description('Coupon discount.')->required(),
            'shipping_cents' => $schema->integer()->description('Shipping charge.')->required(),
            'total_cents' => $schema->integer()->description('Amount charged: subtotal - discount + shipping.')->required(),
            'coupon_code' => $schema->string()->nullable()->required(),
            'item_count' => $schema->integer()->description('Total units across all lines.')->required(),
            'shipping_country' => $schema->string()->description('ISO 3166-1 alpha-2 code.')->required(),
            'updated_at' => $schema->string()->format('date-time')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function customer(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'name' => $schema->string()->required(),
            'email' => $schema->string()->required(),
            'country' => $schema->string()->description('ISO 3166-1 alpha-2 code.')->required(),
            'city' => $schema->string()->required(),
            'tier' => $schema->string()->enum(['standard', 'silver', 'gold'])->required(),
            'marketing_opt_in' => $schema->boolean()->required(),
            'created_at' => $schema->string()->format('date-time')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function product(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'sku' => $schema->string()->required(),
            'name' => $schema->string()->required(),
            'category' => $schema->string()->enum(self::CATEGORIES)->required(),
            'price_cents' => $schema->integer()->description('Current unit price.')->required(),
            'active' => $schema->boolean()->description('False when the product is no longer sold.')->required(),
            'created_at' => $schema->string()->format('date-time')->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function refund(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
            'order_id' => $schema->integer()->required(),
            'amount_cents' => $schema->integer()->required(),
            'reason' => $schema->string()->enum(self::REFUND_REASONS)->required(),
            'status' => $schema->string()->enum(['pending', 'approved', 'rejected'])->required(),
            'created_at' => $schema->string()->format('date-time')->required(),
            'note' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function pageMeta(JsonSchema $schema): array
    {
        return [
            'current_page' => $schema->integer()->required(),
            'per_page' => $schema->integer()->required(),
            'total' => $schema->integer()->description('Number of matching records on all pages.')->required(),
            'last_page' => $schema->integer()->required(),
        ];
    }

    public static function nextCursor(JsonSchema $schema): mixed
    {
        return $schema->string()->nullable()->description('Pass as `cursor` to get the next page. Null on the last page.')->required();
    }

    public static function cursor(JsonSchema $schema): mixed
    {
        return $schema->string()->description('Cursor from `next_cursor` of the previous page. Omit for the first page.');
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, string>
     */
    public static function in(array $values): array
    {
        return ['in:'.implode(',', $values)];
    }
}
