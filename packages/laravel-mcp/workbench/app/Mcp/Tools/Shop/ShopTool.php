<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Tools\Shop;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use RuntimeException;
use Workbench\App\Shop\ShopData;

/**
 * A tool of the demo shop. Arguments that the schema does not list are
 * refused, as in the corpus harness, and a missing record or a broken rule
 * becomes an error result with the same text as the corpus fakes.
 */
abstract class ShopTool extends Tool
{
    /**
     * Validation rules, one key for each argument.
     *
     * @return array<string, mixed>
     */
    abstract protected function rules(): array;

    /**
     * @param  array<string, mixed>  $input
     */
    abstract protected function respond(array $input, ShopData $shop): Response|ResponseFactory;

    public function handle(Request $request, ShopData $shop): Response|ResponseFactory
    {
        $allowed = array_filter(array_keys($this->rules()), fn (string $key): bool => ! str_contains($key, '.'));

        foreach (array_keys($request->all()) as $key) {
            if (! in_array($key, $allowed, true)) {
                return Response::error("Unknown argument [{$key}]. Allowed: ".(implode(', ', $allowed) ?: 'none').'.');
            }
        }

        $input = $request->validate($this->rules());

        try {
            return $this->respond($input, $shop);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
