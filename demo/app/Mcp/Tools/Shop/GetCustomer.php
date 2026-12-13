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
class GetCustomer extends ShopTool
{
    protected string $name = 'get_customer';

    protected string $description = 'Get one customer by id.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->required(),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return ShopSchema::customer($schema);
    }

    protected function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer:strict'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        return Response::structured($shop->customer($input['customer_id']));
    }
}
