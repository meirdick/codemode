<?php

declare(strict_types=1);

namespace App\Demo;

use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\Events\RunnerFailed;
use Illuminate\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use RuntimeException;
use Throwable;

/**
 * Demo tooling. A small MCP client that sends one JSON-RPC message the way a
 * 2026-07-28 client does (no session) to an MCP route of this app:
 *
 * - in process: a new Laravel application for each request, through the
 *   HTTP kernel (routes, middleware, the laravel/mcp transport; no socket);
 * - over HTTP: to a running server, for example `php artisan serve`.
 *
 * In process it can set config values for the request (for example
 * codemode.default) and it keeps the code mode events and the reported
 * exceptions of the request.
 */
final class McpClient
{
    private int $id = 0;

    /**
     * @param  string|null  $baseUrl  null: in process; else for example http://127.0.0.1:8000
     * @param  array<string, mixed>  $config  in process only: config values for each request
     */
    public function __construct(
        private readonly string $path = '/mcp/corpus',
        private readonly ?string $baseUrl = null,
        private readonly ?string $token = null,
        private readonly array $config = [],
        private readonly float $timeoutSeconds = 60.0,
    ) {}

    public function executeCode(mixed $code): McpCall
    {
        return $this->send('tools/call', ['name' => 'execute_code', 'arguments' => $code === null ? (object) [] : ['code' => $code]]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function send(string $method, array $params = []): McpCall
    {
        $id = ++$this->id;
        $params['_meta'] = [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ];
        $body = json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => $method,
            ...(isset($params['name']) ? ['Mcp-Name' => (string) $params['name']] : []),
            ...($this->token !== null ? ['Authorization' => 'Bearer '.$this->token] : []),
        ];

        return $this->baseUrl === null ? $this->sendInProcess($id, $body, $headers) : $this->sendHttp($id, $body, $headers);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function sendInProcess(int $id, string $body, array $headers): McpCall
    {
        $previous = Container::getInstance();
        // The new application sets these statics; the console app needs its own back.
        $resolver = Model::getConnectionResolver();
        $dispatcher = Model::getEventDispatcher();

        /** @var Application $app */
        $app = require base_path('bootstrap/app.php');
        $config = $this->config;
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($config): void {
            foreach ($config as $key => $value) {
                $app['config']->set($key, $value);
            }
        });

        $causes = [];
        $executed = null;
        $failed = null;
        $app->booted(function (Application $app) use (&$causes, &$executed, &$failed): void {
            $handler = $app->make(ExceptionHandler::class);
            if (method_exists($handler, 'reportable')) {
                // Returns nothing, so Laravel still logs the exception as usual.
                $handler->reportable(function (Throwable $e) use (&$causes): void {
                    $causes[] = self::chain($e);
                });
            }
            $app['events']->listen(ProgramExecuted::class, function (ProgramExecuted $e) use (&$executed): void {
                $executed = $e;
            });
            $app['events']->listen(RunnerFailed::class, function (RunnerFailed $e) use (&$failed): void {
                $failed = $e;
            });
        });

        $server = [];
        foreach ($headers as $name => $value) {
            $server[$name === 'Content-Type' ? 'CONTENT_TYPE' : 'HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $request = Request::create($this->path, 'POST', [], [], [], $server, $body);

        $kernel = $app->make(HttpKernel::class);

        try {
            $started = hrtime(true);
            $response = $kernel->handle($request);
            $content = $response->getContent();
            if ($content === false || $content === '') {
                // A streamed response (text/event-stream).
                ob_start();
                $response->sendContent();
                $content = (string) ob_get_clean();
            }
            $ms = (hrtime(true) - $started) / 1e6;
            $kernel->terminate($request, $response);

            $call = McpCall::parse($id, $response->getStatusCode(), (string) $response->headers->get('Content-Type'), $content, $ms);
            $call->causes = $causes;
            $call->executed = $executed;
            $call->failed = $failed;

            return $call;
        } finally {
            $app->flush();
            Container::setInstance($previous);
            if ($resolver !== null) {
                Model::setConnectionResolver($resolver);
            }
            if ($dispatcher !== null) {
                Model::setEventDispatcher($dispatcher);
            }
            if ($previous instanceof Application) {
                Facade::clearResolvedInstances();
                Facade::setFacadeApplication($previous);
            }
        }
    }

    /**
     * "message (Class) <- previous message (Class) <- ...", without paths.
     */
    public static function chain(Throwable $e): string
    {
        $parts = [];
        for ($t = $e; $t !== null; $t = $t->getPrevious()) {
            $parts[] = trim($t->getMessage()).' ('.class_basename($t).')';
        }

        return implode(' <- ', $parts);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function sendHttp(int $id, string $body, array $headers): McpCall
    {
        $curl = curl_init(rtrim((string) $this->baseUrl, '/').$this->path);
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }
        $responseHeaders = [];
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int) ($this->timeoutSeconds * 1000),
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$responseHeaders): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);
        $started = hrtime(true);
        $content = curl_exec($curl);
        $ms = (hrtime(true) - $started) / 1e6;

        if ($content === false) {
            throw new RuntimeException('HTTP request failed: '.curl_error($curl));
        }

        return McpCall::parse($id, (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $responseHeaders['content-type'] ?? '', (string) $content, $ms);
    }
}
