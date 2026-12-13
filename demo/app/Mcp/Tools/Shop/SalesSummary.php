<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop;

use App\Mcp\Tools\Shop\Concerns\SalesStaffOnly;
use App\Shop\ShopData;
use DateTimeImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[IsOpenWorld(false)]
class SalesSummary extends ShopTool
{
    use SalesStaffOnly;

    protected string $name = 'sales_summary';

    protected string $description = 'Aggregate sales between two days, grouped by day, ISO week, month, category or status. Cancelled orders are excluded unless group_by is "status". Refunds are not subtracted.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('First day, inclusive (UTC).')->required(),
            'to' => $schema->string()->format('date')->description('Last day, inclusive (UTC).')->required(),
            'group_by' => $schema->string()->enum(['day', 'week', 'month', 'category', 'status'])->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        $totals = [
            'orders' => $schema->integer()->required(),
            'units' => $schema->integer()->required(),
            'gross_cents' => $schema->integer()->required(),
            'discount_cents' => $schema->integer()->required(),
            'net_cents' => $schema->integer()->required(),
        ];

        return [
            'from' => $schema->string()->format('date')->required(),
            'to' => $schema->string()->format('date')->required(),
            'group_by' => $schema->string()->required(),
            'currency' => $schema->string()->required(),
            'rows' => $schema->array()->items($schema->object([
                'key' => $schema->string()->description('Group key: "2026-11-03" (day), "2026-W45" (ISO week), "2026-11" (month), or the category or status name.')->required(),
                'orders' => $schema->integer()->description('Orders in the group. With group_by "category", orders that contain at least one item of the category.')->required(),
                'units' => $schema->integer()->required(),
                'gross_cents' => $schema->integer()->description('Line totals before discount. Shipping is not included.')->required(),
                'discount_cents' => $schema->integer()->description('Coupon discounts. With group_by "category", split across lines by value.')->required(),
                'net_cents' => $schema->integer()->description('gross_cents - discount_cents.')->required(),
            ]))->description('Sorted by key. Groups with no sales are left out.')->required(),
            'totals' => $schema->object($totals)->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'from' => ['required', 'string', 'date_format:Y-m-d'],
            'to' => ['required', 'string', 'date_format:Y-m-d'],
            'group_by' => ['required', 'string', 'in:day,week,month,category,status'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        ShopData::checkDates($input['from'], $input['to'], 'from', 'to');

        $groups = [];
        $totals = $this->blank();

        foreach ($shop->salesLines($input['from'], $input['to'], $input['group_by'] === 'status') as $line) {
            $key = $this->key($input['group_by'], $line, $shop);
            $groups[$key] = $this->add($groups[$key] ?? $this->blank(), $line);
            $totals = $this->add($totals, $line);
        }

        uksort($groups, fn (string|int $a, string|int $b): int => strcmp((string) $a, (string) $b) < 0 ? -1 : 1);

        $rows = array_map(fn (string|int $key, array $group): array => ['key' => (string) $key, ...$this->shape($group)], array_keys($groups), $groups);

        return Response::structured([
            'from' => $input['from'],
            'to' => $input['to'],
            'group_by' => $input['group_by'],
            'currency' => 'USD',
            'rows' => $rows,
            'totals' => $this->shape($totals),
        ]);
    }

    /**
     * @param  array{order: array<string, mixed>, item: array<string, mixed>, discount: int}  $line
     */
    protected function key(string $groupBy, array $line, ShopData $shop): string
    {
        $day = substr($line['order']['placed_at'], 0, 10);

        return match ($groupBy) {
            'day' => $day,
            'week' => (new DateTimeImmutable("{$day}T00:00:00Z"))->format('o-\WW'),
            'month' => substr($day, 0, 7),
            'category' => $shop->find('products', 'id', $line['item']['product_id'])['category'] ?? '',
            default => $line['order']['status'],
        };
    }

    /**
     * @return array{orders: array<int, true>, units: int, gross_cents: int, discount_cents: int}
     */
    protected function blank(): array
    {
        return ['orders' => [], 'units' => 0, 'gross_cents' => 0, 'discount_cents' => 0];
    }

    /**
     * @param  array{orders: array<int, true>, units: int, gross_cents: int, discount_cents: int}  $group
     * @param  array{order: array<string, mixed>, item: array<string, mixed>, discount: int}  $line
     * @return array{orders: array<int, true>, units: int, gross_cents: int, discount_cents: int}
     */
    protected function add(array $group, array $line): array
    {
        $group['orders'][$line['order']['id']] = true;
        $group['units'] += $line['item']['quantity'];
        $group['gross_cents'] += $line['item']['line_total_cents'];
        $group['discount_cents'] += $line['discount'];

        return $group;
    }

    /**
     * @param  array{orders: array<int, true>, units: int, gross_cents: int, discount_cents: int}  $group
     * @return array<string, int>
     */
    protected function shape(array $group): array
    {
        return [
            'orders' => count($group['orders']),
            'units' => $group['units'],
            'gross_cents' => $group['gross_cents'],
            'discount_cents' => $group['discount_cents'],
            'net_cents' => $group['gross_cents'] - $group['discount_cents'],
        ];
    }
}
