<?php

declare(strict_types=1);

namespace CodeMode\Mcp\Methods;

use CodeMode\Mcp\Tools\ExecuteCode;
use Generator;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Server\Methods\CallTool as BaseCallTool;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;

/**
 * tools/call of a server with the HasCodeMode trait (SPEC.md rule 14.36b).
 *
 * Models call the names of the execute_code signatures as direct tools.
 * laravel/mcp answers "Tool [x] not found." (-32602). For a tool of the
 * catalog that the current request may see, this method adds where to call
 * it:
 *
 * - a tool in the CodeMode::class scope: `x is not a listed tool. Call it
 *   in execute_code as tools.<program name>(...). Or run it with
 *   execute_tools.`
 * - another tool of the catalog: `x is not a listed tool. Run it with
 *   execute_tools.`
 *
 * The code and every other error stay as laravel/mcp gives them.
 */
class CallTool extends BaseCallTool
{
    /**
     * @return JsonRpcResponse|Generator<JsonRpcResponse>
     *
     * @throws JsonRpcException
     */
    public function handle(JsonRpcRequest $request, ServerContext $context): Generator|JsonRpcResponse
    {
        try {
            return parent::handle($request, $context);
        } catch (JsonRpcException $e) {
            $name = $request->params['name'] ?? null;

            if (! is_string($name) || $e->getMessage() !== "Tool [{$name}] not found.") {
                throw $e;
            }

            $text = self::text($name, $context);

            if ($text === null) {
                throw $e;
            }

            throw new JsonRpcException("{$e->getMessage()} {$text}", $e->getCode(), $request->id);
        }
    }

    /**
     * The text after "Tool [x] not found.", or null when the catalog has no
     * tool of that name that the request may see.
     */
    public static function text(string $name, ServerContext $context): ?string
    {
        $executeCode = $context->tools()->first(fn (Tool $tool): bool => $tool instanceof ExecuteCode);
        $catalog = $executeCode instanceof ExecuteCode ? $executeCode->codeCatalog() : null;
        $found = $catalog?->find($name);

        if ($found === null) {
            return null;
        }

        if (! $found['scope']) {
            return "{$name} is not a listed tool. Run it with execute_tools.";
        }

        $run = $found['host'] === $name ? 'it' : $found['host'];

        return "{$name} is not a listed tool. Call it in execute_code as tools.{$found['program']}(...). Or run {$run} with execute_tools.";
    }
}
