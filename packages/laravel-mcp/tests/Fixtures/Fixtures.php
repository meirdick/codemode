<?php

declare(strict_types=1);

/*
 * Servers and tools of the feature tests. Loaded by tests/Pest.php.
 */

namespace CodeMode\Mcp\Tests\Fixtures;

use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use CodeMode\Mcp\Tools\ExecuteCode;
use Generator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tools\ToolSearch;
use LogicException;
use RuntimeException;
use Workbench\App\Mcp\Tools\Shop\GetCustomer;
use Workbench\App\Mcp\Tools\Shop\GetOrder;

// ---------------------------------------------------------------- servers

/** Both keys: execute_code covers GetCustomer and GetOrder only. */
class BothKeysServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => [GetCustomer::class, GetOrder::class],
        ToolSearch::class => [DeleteCustomer::class],
    ];
}

/** GetOrder is a plain listed tool and in the code mode scope too. */
class DirectAlsoServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        GetOrder::class,
        CodeMode::class => [GetOrder::class, GetCustomer::class],
        ToolSearch::class => [DeleteCustomer::class],
    ];
}

/** A scope tool whose MCP name is not a program name. */
class HyphenServer extends Server
{
    use HasCodeMode;

    public function boot(): void
    {
        $this->tools = [CodeMode::class => [new NamedTool('get-report')]];
    }
}

/** Only read-only tools in scope; one of them is not closed-world. */
class ReadOnlyServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => [ClosedReader::class, OpenReader::class],
        ToolSearch::class => [DeleteCustomer::class],
    ];
}

/** Only read-only, closed-world tools in scope. */
class ClosedServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [ClosedReader::class]];
}

/** A read-only tool and a writer that is not destructive. */
class SafeWriteServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [ClosedReader::class, SafeWriter::class]];
}

/** The trait and a ToolSearch group, no CodeMode key: no execute_code. */
class SearchOnlyServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        ToolSearch::class => [GetOrder::class],
    ];
}

/** The trait and plain tools only. */
class PlainServer extends Server
{
    use HasCodeMode;

    protected array $tools = [Ping::class, Pong::class];
}

/** Plain tools beside the keys, and GetOrder in both lists. */
class MixedServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        Ping::class,
        CodeMode::class => [GetOrder::class, GetCustomer::class],
        ToolSearch::class => [DeleteCustomer::class, GetOrder::class],
        Pong::class,
    ];
}

/** Two tools per page of tools/list. */
class PagedServer extends Server
{
    use HasCodeMode;

    public int $defaultPaginationLength = 2;

    protected array $tools = [
        Ping::class,
        CodeMode::class => [GetOrder::class],
        Pong::class,
    ];
}

/** boot() adds a tool to the CodeMode group. */
class BootingServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [GetOrder::class]];

    protected function boot(): void
    {
        $this->tools[CodeMode::class][] = new GetCustomer;
    }
}

/** No trait: boot() calls CodeMode::rewrite(), for a server that overrides start(). */
class RewriteInBootServer extends Server
{
    protected array $tools = [CodeMode::class => [GetCustomer::class]];

    public function start(): void
    {
        parent::start();
    }

    protected function boot(): void
    {
        $this->tools = CodeMode::rewrite($this->tools);
    }
}

/** A plain tool named execute_code beside the CodeMode group. */
class ClashingServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [GetOrder::class], ClashingTool::class];
}

/** ExecuteCode as a plain tool, with no catalog. */
class ManualServer extends Server
{
    protected array $tools = [ExecuteCode::class];
}

/** The tools of the bridge tests. */
class AccountServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => [
            WhoAmI::class,
            AdminReport::class,
            Picture::class,
            Steps::class,
            Broken::class,
            JsonText::class,
            NotJson::class,
            Flaky::class,
            Strict::class,
        ],
        ToolSearch::class => [DeleteCustomer::class],
    ];
}

/** A catalog that laravel/mcp refuses: two tools with one name. */
class DuplicateServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [Ping::class, PingAgain::class]];
}

/** Two names that collide; the first is for admins only. */
class NamesServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [StatsForAdmins::class, StatsForAll::class]];
}

/** A tool with a schema keyword that the bridge cannot check. */
class LooseServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [Loose::class]];
}

/** 400 tools in the CodeMode group. */
class ManyToolsServer extends Server
{
    use HasCodeMode;

    protected function boot(): void
    {
        $this->tools = [CodeMode::class => array_map(fn (int $i): Tool => new NamedTool("report-number-{$i}"), range(1, 400))];
    }
}

/** One tool that counts how often it is made and how often shouldRegister() runs. */
class CountedServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [Counted::class]];
}

/** A catalog whose tools cannot be resolved: each listing throws. */
class BrokenCatalogServer extends Server
{
    use HasCodeMode;

    protected array $tools = [CodeMode::class => [Unresolvable::class]];
}

// ------------------------------------------------------------------ tools

class Counted extends Tool
{
    public static int $made = 0;

    public static int $checks = 0;

    protected string $name = 'counted';

    public function __construct()
    {
        static::$made++;
    }

    public function shouldRegister(): bool
    {
        static::$checks++;

        return true;
    }

    public function handle(): Response
    {
        return Response::text('counted');
    }
}

class Unresolvable extends Tool
{
    public static int $tries = 0;

    protected string $name = 'unresolvable';

    public function __construct()
    {
        static::$tries++;

        throw new RuntimeException('The tool cannot be made.');
    }

    public function handle(): Response
    {
        return Response::text('never');
    }
}

class NamedTool extends Tool
{
    public function __construct(string $name)
    {
        $this->name = $name;
        $this->description = "Report {$name}.";
    }

    public function handle(): Response
    {
        return Response::text($this->name);
    }
}

class StatsForAdmins extends Tool
{
    protected string $name = 'stats.a';

    public function shouldRegister(Request $request): bool
    {
        return (bool) ($request->user()?->is_admin ?? false);
    }

    public function handle(): Response
    {
        return Response::text('admin stats');
    }
}

class StatsForAll extends Tool
{
    protected string $name = 'stats-a';

    public function handle(): Response
    {
        return Response::text('stats');
    }
}

class Loose extends Tool
{
    protected string $name = 'loose';

    public function toArray(): array
    {
        return [...parent::toArray(), 'inputSchema' => ['type' => 'object', 'properties' => ['a' => ['type' => 'array', 'unevaluatedItems' => false]]]];
    }

    public function handle(): Response
    {
        return Response::text('ran');
    }
}

#[IsReadOnly]
#[IsOpenWorld(false)]
class ClosedReader extends Tool
{
    protected string $name = 'closed_reader';

    protected string $description = 'Read a local number.';

    public function schema(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()];
    }

    public function handle(): ResponseFactory
    {
        return Response::structured(['n' => 1]);
    }
}

#[IsReadOnly]
class OpenReader extends Tool
{
    protected string $name = 'open_reader';

    protected string $description = 'Read a remote number.';

    public function handle(): ResponseFactory
    {
        return Response::structured(['n' => 2]);
    }
}

#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class SafeWriter extends Tool
{
    protected string $name = 'safe_writer';

    protected string $description = 'Add a note.';

    public function handle(): Response
    {
        return Response::text('added');
    }
}

class DeleteCustomer extends Tool
{
    protected string $name = 'delete_customer';

    protected string $description = 'Delete one customer.';

    public function schema(JsonSchema $schema): array
    {
        return ['customer_id' => $schema->integer()->required()];
    }

    public function handle(Request $request): Response
    {
        return Response::text('Customer '.$request->integer('customer_id').' deleted.');
    }
}

class Ping extends Tool
{
    protected string $name = 'ping';

    public function handle(): Response
    {
        return Response::text('pong');
    }
}

class PingAgain extends Ping {}

class Pong extends Tool
{
    protected string $name = 'pong';

    public function handle(): Response
    {
        return Response::text('ping');
    }
}

class ClashingTool extends Tool
{
    protected string $name = 'execute_code';

    public function handle(): Response
    {
        return Response::text('clash');
    }
}

class WhoAmI extends Tool
{
    protected string $name = 'who-am-i';

    protected string $description = 'The name of the signed-in user.';

    public function outputSchema(JsonSchema $schema): array
    {
        return ['name' => $schema->string()->required()];
    }

    public function handle(Request $request): ResponseFactory
    {
        return Response::structured(['name' => $request->user()?->name ?? 'guest']);
    }
}

class AdminReport extends Tool
{
    protected string $name = 'admin_report';

    protected string $description = 'Revenue numbers. Admins only.';

    public function shouldRegister(Request $request): bool
    {
        return (bool) ($request->user()?->is_admin ?? false);
    }

    public function handle(): Response
    {
        return Response::text('{"revenue":100}');
    }
}

class Picture extends Tool
{
    protected string $name = 'picture';

    public function handle(): Response
    {
        return Response::image('aGVsbG8=');
    }
}

class Steps extends Tool
{
    protected string $name = 'steps';

    public function handle(): Generator
    {
        yield Response::notification('notifications/message', ['level' => 'info', 'data' => 'step one']);

        yield Response::text('done');
    }
}

class Broken extends Tool
{
    protected string $name = 'broken';

    public function handle(): Response
    {
        throw new RuntimeException('Database at /var/www/app/secret.php:12 is down.');
    }
}

class JsonText extends Tool
{
    protected string $name = 'json.text';

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }

    public function handle(Request $request): Response
    {
        $request->validate(['id' => ['required', 'integer', 'max:10']]);

        return Response::text('{"empty":{},"list":[],"slash":"a/b","big":12345678901234567890}');
    }
}

/** Structured content that is not JSON data: laravel/mcp gives an error result. */
class NotJson extends Tool
{
    protected string $name = 'not_json';

    public function handle(): ResponseFactory
    {
        return Response::structured(['x' => INF]);
    }
}

/** shouldRegister throws for a call with { boom: true }: a host fault in the dispatcher of laravel/mcp. */
class Flaky extends Tool
{
    protected string $name = 'flaky';

    public function shouldRegister(Request $request): bool
    {
        if ($request->get('boom') === true) {
            throw new LogicException('The flag service is down.');
        }

        return true;
    }

    public function handle(): Response
    {
        return Response::text('ran');
    }
}

/** A schema with no other keys allowed, an enum and a nullable field. */
class Strict extends Tool
{
    public static int $runs = 0;

    /** @var array<string, mixed> */
    public static array $seen = [];

    protected string $name = 'strict';

    public function schema(JsonSchema $schema): array
    {
        return [
            'mode' => $schema->string()->enum(['a', 'b'])->required(),
            'limit' => $schema->integer()->min(1)->max(5),
            'note' => $schema->string()->nullable(),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        static::$runs++;
        static::$seen = $request->all();

        return Response::structured(['arguments' => (object) $request->all()]);
    }
}
