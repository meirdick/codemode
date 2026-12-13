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
class TopProducts extends ShopTool
{
    protected string $name = 'top_products';

    protected string $description = 'Rank products by units sold or by revenue between two days. Cancelled orders are excluded.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->format('date')->description('First day, inclusive (UTC).')->required(),
            'to' => $schema->string()->format('date')->description('Last day, inclusive (UTC).')->required(),
            'metric' => $schema->string()->enum(['units', 'revenue'])->default('revenue'),
            'category' => $schema->string()->enum(ShopSchema::CATEGORIES),
            'limit' => $schema->integer()->min(1)->max(50)->default(10),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'metric' => $schema->string()->enum(['units', 'revenue'])->required(),
            'rows' => $schema->array()->items($schema->object([
                'rank' => $schema->integer()->required(),
                'product_id' => $schema->integer()->required(),
                'sku' => $schema->string()->required(),
                'name' => $schema->string()->required(),
                'category' => $schema->string()->enum(ShopSchema::CATEGORIES)->required(),
                'units' => $schema->integer()->required(),
                'revenue_cents' => $schema->integer()->description('Line totals before discount.')->required(),
            ]))->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'from' => ['required', 'string', 'date_format:Y-m-d'],
            'to' => ['required', 'string', 'date_format:Y-m-d'],
            'metric' => ['string', 'in:units,revenue'],
            'category' => ['string', ...ShopSchema::in(ShopSchema::CATEGORIES)],
            'limit' => ['integer:strict', 'min:1', 'max:50'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        ShopData::checkDates($input['from'], $input['to'], 'from', 'to');

        $metric = $input['metric'] ?? 'revenue';
        $rows = [];

        foreach ($shop->salesLines($input['from'], $input['to'], false) as ['item' => $item]) {
            $product = $shop->find('products', 'id', $item['product_id']);

            if ($product === null || (isset($input['category']) && $product['category'] !== $input['category'])) {
                continue;
            }

            $row = $rows[$product['id']] ?? ['product_id' => $product['id'], 'sku' => $product['sku'], 'name' => $product['name'], 'category' => $product['category'], 'units' => 0, 'revenue_cents' => 0];
            $row['units'] += $item['quantity'];
            $row['revenue_cents'] += $item['line_total_cents'];
            $rows[$product['id']] = $row;
        }

        $key = $metric === 'units' ? 'units' : 'revenue_cents';
        $rows = array_values($rows);

        usort($rows, fn (array $a, array $b): int => $b[$key] <=> $a[$key] ?: $a['product_id'] <=> $b['product_id']);

        $rows = array_slice($rows, 0, $input['limit'] ?? 10);
        $rows = array_map(fn (array $row, int $index): array => ['rank' => $index + 1, ...$row], $rows, array_keys($rows));

        return Response::structured(['metric' => $metric, 'rows' => $rows]);
    }
}
