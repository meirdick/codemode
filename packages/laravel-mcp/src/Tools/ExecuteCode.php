<?php

declare(strict_types=1);

namespace CodeMode\Mcp\Tools;

use CodeMode\Laravel\Host;
use CodeMode\Laravel\HostOptions;
use CodeMode\Laravel\ToolAnnotations;
use CodeMode\Mcp\CatalogBridge;
use CodeMode\Mcp\CodeCatalog;
use Illuminate\Container\Container;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use LogicException;
use Throwable;
use WeakMap;

/**
 * The execute_code meta-tool (SPEC.md rules 14.25 to 14.30, 14.34 to 14.36).
 * CodeMode::rewrite() puts one beside search_tools and execute_tools, with
 * the catalog of the server. It runs the program through codemode/laravel
 * (Host::execute()) with a new CatalogBridge for each run.
 *
 * Its MCP annotations come from the tools in scope (annotations()).
 *
 * An ExecuteCode with no catalog (an app lists the class by hand) throws
 * LogicException from description() and handle() while code mode is on: it
 * has no tools, and the texts of rules 14.26 and 14.28 name search_tools and
 * execute_tools, which such a server may not list.
 */
class ExecuteCode extends Tool
{
    public const NO_CATALOG = 'ExecuteCode has no catalog. Put the tools under the CodeMode::class key of the server\'s $tools and use the HasCodeMode trait. Do not list ExecuteCode by hand.';

    protected string $name = 'execute_code';

    protected string $title = 'Execute Code';

    /**
     * The bridge and the description for each MCP request (the bound
     * mcp.request object). laravel/mcp builds the description of the tool
     * before tools/call runs it (the mirrored-header check of CallTool). The
     * run then uses the same bridge, so the catalog is read once per run.
     *
     * @var WeakMap<Request, array{bridge: CatalogBridge, description: string}>
     */
    protected WeakMap $prepared;

    /**
     * @param  CodeCatalog|null  $catalog  null only for an object that laravel/mcp makes to read the name (the test helpers)
     */
    public function __construct(protected ?CodeCatalog $catalog = null)
    {
        $this->prepared = new WeakMap;
    }

    /**
     * The rules, the limits and the signatures of the tools that the current
     * request may see. A fault of the tool list goes to report(), and the
     * description lists no tools (codemode/laravel); a run then gives the
     * host row.
     *
     * @throws LogicException when the object has no catalog and code mode is on
     */
    public function description(): string
    {
        $host = Container::getInstance()->make(Host::class);

        if (! $host->enabled()) {
            return $host->description([], HostOptions::mcp());
        }

        return $this->prepare()['description'];
    }

    /**
     * The bridge and the description for the bound MCP request, made once
     * per request. Without a bound request, new ones each time.
     *
     * @return array{bridge: CatalogBridge, description: string}
     *
     * @throws LogicException when the object has no catalog
     */
    protected function prepare(): array
    {
        $request = $this->boundRequest();

        if ($request !== null && isset($this->prepared[$request])) {
            return $this->prepared[$request];
        }

        $bridge = $this->catalog()->bridge($request ?? new Request);
        $description = Container::getInstance()->make(Host::class)->description($bridge, HostOptions::mcp($this->directNames()));
        $prepared = ['bridge' => $bridge, 'description' => $description];

        if ($request !== null) {
            $this->prepared[$request] = $prepared;
        }

        return $prepared;
    }

    /**
     * The MCP annotations of execute_code, from the tools in scope that the
     * current request may see (rule 14.36a): read-only when every one is
     * read-only, not destructive when no one that writes is destructive,
     * closed-world when every one is closed-world, never idempotent. With
     * code mode off, with no catalog, or when the catalog cannot be read
     * (the fault goes to report()), it is openWorldHint true alone.
     *
     * @return array<string, mixed>
     */
    public function annotations(): array
    {
        if ($this->catalog === null || ! Container::getInstance()->make(Host::class)->enabled()) {
            return ['openWorldHint' => true];
        }

        // The bridge of the description: the catalog is read once per request.
        $bridge = $this->prepare()['bridge'];

        try {
            return ToolAnnotations::forProgram(array_values($bridge->annotations()));
        } catch (Throwable) {
            // description() reports the fault of the tool list.
            return ['openWorldHint' => true];
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()
                ->description('The program: JavaScript, the body of an async function. End it with return <answer>.')
                ->required(),
        ];
    }

    /**
     * The code argument goes to Host::execute() as the model sent it. A
     * missing code or a code that is not a string is the program error row
     * of rule 14.25.
     *
     * @return Response|array<int, Response> the notifications of the tools first, then the answer
     *
     * @throws LogicException when the object has no catalog and code mode is on
     */
    public function handle(Request $request): Response|array
    {
        $host = Container::getInstance()->make(Host::class);
        $catalog = $host->enabled() ? $this->catalog() : ($this->catalog ?? new CodeCatalog([]));

        $bridge = $this->takeBridge() ?? $catalog->bridge($request);
        $answer = $host->execute($request->get('code'), $bridge, HostOptions::mcp());
        $response = $answer->isError ? Response::error($answer->text) : Response::text($answer->text);

        return $bridge->notifications() === [] ? $response : [...$bridge->notifications(), $response];
    }

    /**
     * The catalog of this tool, or null for an object that laravel/mcp
     * makes to read the name.
     */
    public function codeCatalog(): ?CodeCatalog
    {
        return $this->catalog;
    }

    /**
     * The scope tools that the server also lists directly. A Throwable goes
     * to report(): the description then names none.
     *
     * @return list<string>
     */
    protected function directNames(): array
    {
        try {
            return $this->catalog()->directNames();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    protected function catalog(): CodeCatalog
    {
        return $this->catalog ?? throw new LogicException(self::NO_CATALOG);
    }

    /**
     * The bridge that description() made for the current MCP request. It
     * is given out once.
     */
    protected function takeBridge(): ?CatalogBridge
    {
        $request = $this->boundRequest();

        if ($request === null || ! isset($this->prepared[$request])) {
            return null;
        }

        $bridge = $this->prepared[$request]['bridge'];
        unset($this->prepared[$request]);

        return $bridge;
    }

    protected function boundRequest(): ?Request
    {
        $container = Container::getInstance();
        $request = $container->bound('mcp.request') ? $container->make('mcp.request') : null;

        return $request instanceof Request ? $request : null;
    }
}
