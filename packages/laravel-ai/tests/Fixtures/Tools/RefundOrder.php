<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class RefundOrder implements Approvable, Tool
{
    use InteractsWithApprovals;

    public static int $calls = 0;

    public function name(): string
    {
        return 'refund_order';
    }

    public function description(): string
    {
        return 'Refund an order. Needs approval.';
    }

    public function handle(Request $request): string
    {
        static::$calls++;

        return "Refunded order {$request['order_id']}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
        ];
    }
}
