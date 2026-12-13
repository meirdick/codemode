<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ListOrders implements Tool
{
    public static int $calls = 0;

    public function name(): string
    {
        return 'list_orders';
    }

    public function description(): string
    {
        return 'List the orders of a customer as JSON.';
    }

    public function handle(Request $request): string
    {
        static::$calls++;

        $orders = [
            7 => [['id' => 1, 'total' => 120], ['id' => 2, 'total' => 80]],
            8 => [['id' => 3, 'total' => 15]],
        ];

        return json_encode(['orders' => $orders[$request['customer_id']] ?? []]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->description('The customer.')->required(),
        ];
    }
}
