<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class IssueCredit implements Approvable, Tool
{
    use InteractsWithApprovals;

    public static int $calls = 0;

    public function name(): string
    {
        return 'issue_credit';
    }

    public function description(): string
    {
        return 'Give a customer store credit. Over 100 needs approval.';
    }

    public function handle(Request $request): string
    {
        static::$calls++;

        return json_encode(['credited' => $request['amount']]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()->required(),
            'amount' => $schema->integer()->required(),
        ];
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        return ($request['amount'] ?? 0) > 100;
    }
}
