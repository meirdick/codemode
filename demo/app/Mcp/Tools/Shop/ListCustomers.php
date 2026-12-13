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
class ListCustomers extends ShopTool
{
    protected string $name = 'list_customers';

    protected string $description = 'List all customers. For filters, use search_customers.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'sort' => $schema->string()->enum(['id', 'name', 'created_at'])->default('id'),
            'direction' => $schema->string()->enum(['asc', 'desc'])->default('asc'),
            'page' => $schema->integer()->min(1)->default(1),
            'per_page' => $schema->integer()->min(1)->max(100)->default(25),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->array()->items($schema->object(ShopSchema::customer($schema)))->required(),
            'meta' => $schema->object(ShopSchema::pageMeta($schema))->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'sort' => ['string', 'in:id,name,created_at'],
            'direction' => ['string', 'in:asc,desc'],
            'page' => ['integer:strict', 'min:1'],
            'per_page' => ['integer:strict', 'min:1', 'max:100'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        $sort = $input['sort'] ?? 'id';
        $direction = ($input['direction'] ?? 'asc') === 'desc' ? -1 : 1;
        $rows = $shop->db['customers'];

        usort($rows, fn (array $a, array $b): int => $direction * (is_string($a[$sort])
            ? strcmp($a[$sort], $b[$sort]) <=> 0 ?: $a['id'] <=> $b['id']
            : ($a[$sort] <=> $b[$sort] ?: $a['id'] <=> $b['id'])));

        return Response::structured(ShopData::pagePage($rows, $input, 25));
    }
}
