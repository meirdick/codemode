<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Strict;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * A strict tool: the provider guarantees that a direct call matches the schema.
 */
#[Strict]
class ChargeCard implements Tool
{
    /** @var list<array<string, mixed>> */
    public static array $received = [];

    public function name(): string
    {
        return 'charge_card';
    }

    public function description(): string
    {
        return 'Charge a card. The amount is in cents.';
    }

    public function handle(Request $request): string
    {
        static::$received[] = $request->all();

        return json_encode(['charged' => $request['amount']]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->required(),
            'amount' => $schema->integer()->min(1)->max(10_000)->required(),
        ];
    }
}
