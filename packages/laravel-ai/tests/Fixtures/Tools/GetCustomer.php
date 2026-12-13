<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use RuntimeException;

class GetCustomer implements Tool
{
    public static int $calls = 0;

    public static ?string $lastToolCallId = null;

    public function name(): string
    {
        return 'get_customer';
    }

    public function description(): string
    {
        return 'Get one customer by email.';
    }

    public function handle(Request $request): string
    {
        static::$calls++;
        static::$lastToolCallId = $request->toolCallId();

        return match ($request['email']) {
            'ada@example.com' => json_encode(['id' => 7, 'name' => 'Ada', 'tags' => (object) []]),
            'bob@example.com' => json_encode(['id' => 8, 'name' => 'Bob', 'tags' => (object) []]),
            default => throw new RuntimeException("Customer [{$request['email']}] not found."),
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'email' => $schema->string()->required(),
        ];
    }
}
