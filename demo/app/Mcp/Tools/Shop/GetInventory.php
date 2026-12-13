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
class GetInventory extends ShopTool
{
    protected string $name = 'get_inventory';

    protected string $description = 'Get stock levels for up to 50 products, per warehouse. Returns JSON. Ids that do not exist are listed separately; they do not cause an error.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_ids' => $schema->array()->items($schema->integer())->min(1)->max(50)->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'product_ids' => ['required', 'list', 'min:1', 'max:50'],
            'product_ids.*' => ['integer:strict'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $found = $unknown = [];

        foreach (array_values(array_unique($input['product_ids'])) as $id) {
            $inventory = $shop->find('inventory', 'product_id', $id);

            if ($inventory === null) {
                $unknown[] = $id;

                continue;
            }

            $found[] = [
                'product_id' => $id,
                'sku' => $shop->find('products', 'id', $id)['sku'] ?? null,
                'reorder_point' => $inventory['reorder_point'],
                'warehouses' => (object) array_map(fn (array $stock): array => [
                    'on_hand' => $stock['on_hand'],
                    'reserved' => $stock['reserved'],
                ], $inventory['stock']),
            ];
        }

        return Response::text((string) json_encode([
            'as_of' => ShopData::TODAY.'T06:00:00Z',
            'products' => $found,
            'unknown_product_ids' => $unknown,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
