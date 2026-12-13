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
class SearchCustomers extends ShopTool
{
    protected string $name = 'search_customers';

    protected string $description = 'Search customers by name or email and filter by country, tier and sign-up date. Results are sorted by id.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->min(2)->description('Case-insensitive text to find in the name or email.'),
            'country' => $schema->string()->pattern('^[A-Z]{2}$')->description('ISO 3166-1 alpha-2 code, for example "DE".'),
            'tier' => $schema->string()->enum(['standard', 'silver', 'gold']),
            'created_from' => $schema->string()->format('date')->description('Only customers who signed up on or after this day.'),
            'created_to' => $schema->string()->format('date')->description('Only customers who signed up on or before this day.'),
            'page' => $schema->integer()->min(1)->default(1),
            'per_page' => $schema->integer()->min(1)->max(50)->default(15),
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
            'query' => ['string', 'min:2'],
            'country' => ['string', 'regex:/^[A-Z]{2}$/'],
            'tier' => ['string', 'in:standard,silver,gold'],
            'created_from' => ['string', 'date_format:Y-m-d'],
            'created_to' => ['string', 'date_format:Y-m-d'],
            'page' => ['integer:strict', 'min:1'],
            'per_page' => ['integer:strict', 'min:1', 'max:50'],
        ];
    }

    protected function respond(array $input, ShopData $shop): Response|ResponseFactory
    {
        ShopData::checkDates($input['created_from'] ?? null, $input['created_to'] ?? null, 'created_from', 'created_to');

        $query = isset($input['query']) ? mb_strtolower($input['query']) : null;

        $rows = array_filter($shop->db['customers'], fn (array $customer): bool => ($query === null || str_contains(mb_strtolower($customer['name']), $query) || str_contains($customer['email'], $query))
            && (! isset($input['country']) || $customer['country'] === $input['country'])
            && (! isset($input['tier']) || $customer['tier'] === $input['tier'])
            && ShopData::inRange($customer['created_at'], $input['created_from'] ?? null, $input['created_to'] ?? null));

        return Response::structured(ShopData::pagePage(array_values($rows), $input, 15));
    }
}
