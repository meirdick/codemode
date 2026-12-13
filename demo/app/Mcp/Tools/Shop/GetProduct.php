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
class GetProduct extends ShopTool
{
    protected string $name = 'get_product';

    protected string $description = 'Get one product by id or by SKU. Give exactly one of them.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer(),
            'sku' => $schema->string(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            ...ShopSchema::product($schema),
            'description' => $schema->string()->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'product_id' => ['integer:strict'],
            'sku' => ['string'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        if (isset($input['product_id']) === isset($input['sku'])) {
            return Response::error('Give exactly one of product_id or sku.');
        }

        $product = isset($input['product_id'])
            ? $shop->find('products', 'id', $input['product_id'])
            : collect($shop->db['products'])->first(fn (array $product): bool => mb_strtolower($product['sku']) === mb_strtolower($input['sku']));

        if ($product === null) {
            throw new RuntimeException(isset($input['product_id']) ? "Product {$input['product_id']} not found." : "Product with SKU \"{$input['sku']}\" not found.");
        }

        return Response::structured($product);
    }
}
