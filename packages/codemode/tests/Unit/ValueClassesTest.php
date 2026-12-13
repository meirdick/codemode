<?php

declare(strict_types=1);

use CodeMode\Contract;
use CodeMode\ErrorType;
use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Limits;
use CodeMode\RunError;
use CodeMode\RunInputs;
use CodeMode\RunnerFault;
use CodeMode\RunResult;
use CodeMode\ToolDefinition;

it('is contract version 1', function (): void {
    expect(Contract::VERSION)->toBe(1);
});

it('has the error types and runner faults of the contract', function (): void {
    expect(array_map(fn (ErrorType $t): string => $t->value, ErrorType::cases()))->toBe(['syntax', 'unsupported', 'runtime', 'tool', 'limit'])
        ->and(array_map(fn (RunnerFault $f): string => $f->value, RunnerFault::cases()))->toBe(['not_installed', 'misconfigured', 'unreachable', 'auth', 'capacity', 'lost']);
});

describe('Limits', function (): void {
    it('has the defaults of rule 2.4 and no step cap', function (): void {
        $limits = new Limits;

        expect([$limits->timeoutMs, $limits->maxToolCalls, $limits->maxOutputBytes, $limits->maxMemoryBytes])->toBe([10000, 50, 65536, 67108864])
            ->and(property_exists($limits, 'maxSteps'))->toBeFalse();
    });

    it('refuses values below the floor', function (array $arguments): void {
        expect(fn () => new Limits(...$arguments))->toThrow(InvalidArgumentException::class);
    })->with([
        'timeout 99' => [['timeoutMs' => 99]],
        'tool calls 0' => [['maxToolCalls' => 0]],
        'output 0' => [['maxOutputBytes' => 0]],
        'memory -1' => [['maxMemoryBytes' => -1]],
    ]);

    it('accepts the floor', function (): void {
        expect((new Limits(100, 1, 1, 1))->timeoutMs)->toBe(100);
    });

    it('reads snake case keys, ints and digit strings, and skips other keys', function (): void {
        $limits = Limits::fromArray(['timeout_ms' => '2500', 'max_tool_calls' => 7, 'max_source_bytes' => 65536]);

        expect([$limits->timeoutMs, $limits->maxToolCalls, $limits->maxOutputBytes])->toBe([2500, 7, 65536]);
    });

    it('refuses other values in fromArray and names the key', function (mixed $value): void {
        expect(fn () => Limits::fromArray(['max_tool_calls' => $value]))->toThrow(InvalidArgumentException::class, 'max_tool_calls');
    })->with([['abc'], ['1.5'], [1.5], [true], [null], [''], [' 5'], ['-5'], ['0']]);
});

describe('RunInputs', function (): void {
    it('takes a seed of 0 to 4294967295', function (): void {
        expect((new RunInputs(seed: 0))->seed)->toBe(0)
            ->and((new RunInputs(seed: 4294967295))->seed)->toBe(4294967295)
            ->and(fn () => new RunInputs(seed: -1))->toThrow(InvalidArgumentException::class)
            ->and(fn () => new RunInputs(seed: 4294967296))->toThrow(InvalidArgumentException::class);
    });

    it('replaces null with the host clock and a random seed of 1 or more (rule 9.3)', function (): void {
        $before = (int) floor(microtime(true) * 1000);
        $inputs = (new RunInputs)->resolve();

        expect($inputs->isResolved())->toBeTrue()
            ->and($inputs->nowMs)->toBeGreaterThanOrEqual($before)
            ->and($inputs->seed)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(4294967295)
            ->and((new RunInputs(5, 0))->resolve())->toEqual(new RunInputs(5, 0));
    });
});

describe('RunError', function (): void {
    it('cuts the message to 4096 bytes on a character boundary (rule 7.8)', function (): void {
        $ascii = new RunError(ErrorType::Runtime, str_repeat('x', 5000));
        $multi = new RunError(ErrorType::Runtime, 'a'.str_repeat('é', 3000));

        expect(strlen($ascii->message))->toBe(4096)
            ->and(strlen($multi->message))->toBe(4095)
            ->and(preg_match('//u', $multi->message))->toBe(1)
            ->and((new RunError(ErrorType::Tool, 'short'))->message)->toBe('short');
    });

    it('takes 1-based positions and moves the line by an offset', function (): void {
        $error = new RunError(ErrorType::Syntax, 'SyntaxError: x', 2, 5);

        expect($error->withLineOffset(1)->line)->toBe(3)
            ->and($error->withLineOffset(1)->column)->toBe(5)
            ->and((new RunError(ErrorType::Syntax, 'x'))->withLineOffset(1)->line)->toBeNull()
            ->and(fn () => new RunError(ErrorType::Syntax, 'x', 0))->toThrow(InvalidArgumentException::class);
    });
});

describe('RunResult', function (): void {
    it('decodes the value from the json (rule 2.5)', function (): void {
        $result = RunResult::success('{"a":{},"b":[],"c":1.0}', inputs());

        expect($result->value['a'])->toBeInstanceOf(stdClass::class)
            ->and($result->value['b'])->toBe([])
            ->and($result->json)->toBe('{"a":{},"b":[],"c":1.0}')
            ->and($result->durationMs)->toBe(0.0);
    });

    it('has noValue only with the json "null" (rules 2.5, 2.6)', function (): void {
        expect(RunResult::success('null', inputs(), true)->noValue)->toBeTrue()
            ->and(RunResult::success('null', inputs())->noValue)->toBeFalse()
            ->and(fn () => RunResult::success('1', inputs(), true))->toThrow(InvalidArgumentException::class);
    });

    it('has an error and json null when it failed', function (): void {
        $result = RunResult::failure(new RunError(ErrorType::Limit, 'Time limit exceeded.'), inputs(), ['a'], 2, 12.5);

        expect([$result->ok, $result->json, $result->value, $result->logs, $result->toolCalls, $result->durationMs])->toBe([false, null, null, ['a'], 2, 12.5])
            ->and(fn () => new RunResult(false, '1', new RunError(ErrorType::Limit, 'x'), inputs()))->toThrow(InvalidArgumentException::class)
            ->and(fn () => new RunResult(true, null, null, inputs()))->toThrow(InvalidArgumentException::class)
            ->and(fn () => new RunResult(false, null, null, inputs()))->toThrow(InvalidArgumentException::class);
    });

    it('refuses a json text that is not JSON with InvalidArgumentException', function (string $json): void {
        expect(fn () => RunResult::success($json, inputs()))->toThrow(InvalidArgumentException::class, 'must be JSON text');
    })->with(['undefined', '', '{a:1}']);

    it('needs resolved inputs (rule 2.7)', function (): void {
        expect(fn () => RunResult::success('1', new RunInputs(nowMs: 1)))->toThrow(InvalidArgumentException::class, 'rule 2.7');
    });

    it('takes only numbers in stats (rule 2.8)', function (): void {
        expect(RunResult::success('1', inputs(), stats: ['startMs' => 3.5, 'dynamicWorkers' => 1])->stats)->toBe(['startMs' => 3.5, 'dynamicWorkers' => 1])
            ->and(fn () => RunResult::success('1', inputs(), stats: ['cost' => '0.01']))->toThrow(InvalidArgumentException::class)
            ->and(fn () => RunResult::success('1', inputs(), stats: [1, 2]))->toThrow(InvalidArgumentException::class);
    });

    it('takes logs as a list of strings', function (): void {
        expect(fn () => RunResult::success('1', inputs(), logs: [1]))->toThrow(InvalidArgumentException::class);
    });
});

describe('ToolDefinition', function (): void {
    it('accepts program names', function (string $name): void {
        expect((new ToolDefinition($name))->name)->toBe($name);
    })->with(['get_order', '$query', '_private', 'CreateInvoice', 'constructor', 'eval', 'x1']);

    it('refuses other names (rule 4.9)', function (string $name): void {
        expect(fn () => new ToolDefinition($name))->toThrow(InvalidArgumentException::class);
    })->with(['get-order', '3d', '', 'delete', 'await', 'let', 'package', 'null', '__proto__', "a\n", 'a b', 'é']);

    it('has the default schema and no output schema', function (): void {
        $tool = new ToolDefinition('t');

        expect([$tool->description, $tool->inputSchema, $tool->outputSchema])->toBe(['', ['type' => 'object'], null]);
    });
});

describe('exceptions', function (): void {
    it('gives RunnerUnavailable a reason, a count and a message that names the runner (rule 2.10)', function (): void {
        $cause = new RuntimeException('connect() failed');
        $e = new RunnerUnavailable('workerd', RunnerFault::Unreachable, 'no answer in 3000 ms', 2, $cause);

        expect([$e->runner, $e->reason, $e->toolCalls, $e->getPrevious()])->toBe(['workerd', RunnerFault::Unreachable, 2, $cause])
            ->and($e->getMessage())->toBe('The workerd runner is unavailable (unreachable): no answer in 3000 ms')
            ->and((new RunnerUnavailable('process', RunnerFault::NotInstalled))->getMessage())->toBe('The process runner is unavailable (not_installed).')
            ->and(fn () => new RunnerUnavailable('x', RunnerFault::Lost, toolCalls: -1))->toThrow(InvalidArgumentException::class);
    });

    it('gives RunAborted a default message', function (): void {
        expect((new RunAborted)->getMessage())->toBe('The run was stopped.');
    });
});
