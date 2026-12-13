<?php

declare(strict_types=1);

// A program cannot pause for approval (SPEC.md rules 14.19, 17.1).

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\RememberingShopAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\IssueCredit;
use CodeMode\Ai\Tests\Fixtures\Tools\RefundOrder;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Responses\Data\ToolCall;

beforeEach(function (): void {
    IssueCredit::$calls = 0;
    RefundOrder::$calls = 0;
});

it('runs an approvable tool from a program when the call needs no approval', function (): void {
    $response = runProgram('return await tools.issue_credit({ customer_id: 7, amount: 50 });', [new CodeMode(tools: [new IssueCredit])]);

    expect(answerOf($response)['result'])->toBe(['credited' => 50])
        ->and(IssueCredit::$calls)->toBe(1);
});

it('fails a call that needs approval with the fixed text, and does not run the tool', function (): void {
    $code = 'try { await tools.issue_credit({ customer_id: 7, amount: 500 }); } catch (e) { return e.message; }';

    $response = runProgram($code, [new CodeMode(tools: [new IssueCredit])]);

    expect(answerOf($response))->toBe([
        'ok' => true,
        'result' => 'tools.issue_credit needs approval. Call it directly, not from a program.',
        'logs' => [],
        'toolCalls' => 1,
    ])->and(IssueCredit::$calls)->toBe(0);
});

it('leaves the approval of a direct call to laravel/ai: the run pauses and resumes', function (): void {
    RememberingShopAgent::fake([
        new ToolCall('call_1', 'execute_code', ['code' => 'try { await tools.refund_order({ order_id: 1 }); } catch (e) { return e.message; }']),
        new ToolCall('call_2', 'refund_order', ['order_id' => 1]),
    ]);

    $user = (object) ['id' => 1];
    $tools = fn (): array => [new CodeMode(tools: [new RefundOrder]), new RefundOrder];

    $paused = (new RememberingShopAgent($tools()))->forUser($user)->prompt('Refund order 1.');

    expect(answerOf($paused)['result'])->toBe('tools.refund_order needs approval. Call it directly, not from a program.')
        ->and($paused->pendingApprovals->pluck('tool')->all())->toBe(['refund_order'])
        ->and(RefundOrder::$calls)->toBe(0);

    RememberingShopAgent::fake(['Refunded.']);

    $resumed = (new RememberingShopAgent($tools()))->continue($paused->conversationId, as: $user)->prompt(Decisions::from(['call_2' => true]));

    expect($resumed->text)->toBe('Refunded.')
        ->and(RefundOrder::$calls)->toBe(1);
});
