<?php

declare(strict_types=1);

use CodeMode\Ai\Tests\Fixtures\Agents\ShopAgent;
use CodeMode\Ai\Tests\TestCase;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\ToolCall;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

/**
 * A recorded Anthropic Messages API response.
 *
 * @param  list<array<string, mixed>>  $content
 */
function anthropicMessage(array $content, string $stopReason = 'end_turn'): array
{
    return [
        'id' => 'msg_'.substr(md5(json_encode($content)), 0, 12),
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-5-5',
        'content' => $content,
        'stop_reason' => $stopReason,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ];
}

/**
 * The tool_result blocks of the last user message of an Anthropic request body.
 *
 * @param  array<string, mixed>  $body
 * @return list<array<string, mixed>>
 */
function toolResultsIn(array $body): array
{
    $last = end($body['messages']);

    return array_values(array_filter($last['content'], fn (array $block): bool => $block['type'] === 'tool_result'));
}

/**
 * The decoded answer of the one execute_code call of an agent response.
 *
 * @return array<string, mixed>
 */
function answerOf(AgentResponse $response): array
{
    $result = $response->toolResults->first(fn ($result): bool => $result->name === 'execute_code');

    return json_decode($result->result, true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Run one program through the agent loop and give the response. The model answers "Done." after the program.
 */
function runProgram(string $code, ?array $tools = null): AgentResponse
{
    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => $code]), 'Done.']);

    return (new ShopAgent($tools))->prompt('Go');
}

/**
 * Check that the agent run went on after the execute_code result.
 */
function expectRunGoesOn(AgentResponse $response): void
{
    expect($response->steps)->toHaveCount(2)
        ->and($response->text)->toBe('Done.')
        ->and($response->toolResults->sole()->failed)->toBeFalse();
}
