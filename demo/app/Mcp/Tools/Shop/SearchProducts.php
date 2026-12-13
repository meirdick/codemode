<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop;

use App\Shop\ShopData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use RuntimeException;

#[IsReadOnly]
#[IsOpenWorld(false)]
class SearchProducts extends ShopTool
{
    protected string $name = 'search_products';

    protected string $description = 'Search the product catalog. All filters are optional. Results are sorted by id.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Case-insensitive text to find in the name or SKU.'),
            'category' => $schema->string()->enum(ShopSchema::CATEGORIES),
            'active' => $schema->boolean()->description('True for products on sale, false for retired products.'),
            'min_price_cents' => $schema->integer()->min(0),
            'max_price_cents' => $schema->integer()->min(0),
            'cursor' => ShopSchema::cursor($schema),
            'limit' => $schema->integer()->min(1)->max(50)->default(25)->description('Records per page.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(ShopSchema::product($schema)))->required(),
            'next_cursor' => ShopSchema::nextCursor($schema),
        ];
    }

    protected function rules(): array
    {
        return [
            'query' => ['string'],
            'category' => ['string', ...ShopSchema::in(ShopSchema::CATEGORIES)],
            'active' => ['boolean:strict'],
            'min_price_cents' => ['integer:strict', 'min:0'],
            'max_price_cents' => ['integer:strict', 'min:0'],
            'cursor' => ['string'],
            'limit' => ['integer:strict', 'min:1', 'max:50'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        if (isset($input['min_price_cents'], $input['max_price_cents']) && $input['min_price_cents'] > $input['max_price_cents']) {
            throw new RuntimeException('min_price_cents is more than max_price_cents.');
        }

        $query = isset($input['query']) ? mb_strtolower($input['query']) : null;

        $rows = array_filter($shop->db['products'], fn (array $product): bool => ($query === null || str_contains(mb_strtolower($product['name']), $query) || str_contains(mb_strtolower($product['sku']), $query))
            && (! isset($input['category']) || $product['category'] === $input['category'])
            && (! isset($input['active']) || $product['active'] === $input['active'])
            && (! isset($input['min_price_cents']) || $product['price_cents'] >= $input['min_price_cents'])
            && (! isset($input['max_price_cents']) || $product['price_cents'] <= $input['max_price_cents']));

        $rows = array_map(fn (array $product): array => Arr::except($product, 'description'), array_values($rows));

        return Response::structured(ShopData::cursorPage($rows, $input, 25));
    }
}
