<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\McpCall;
use App\Demo\McpClient;
use App\Demo\ServedApp;
use App\Demo\Tooling;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

#[Signature('codemode:failures {--only= : An fnmatch glob on the case name}')]
#[Description('Demo tool: each answer row (rule 14.25) and each runner fault text (rule 14.26) over HTTP, against php artisan serve')]
class CodeModeFailures extends Command
{
    /**
     * name => [env, route, code (null: no code argument), expected answer (exact JSON text or a prefix ending in ...), note]
     *
     * @return array<string, array{0: array<string, string>, 1: string, 2: mixed, 3: string, 4: string}>
     */
    private function cases(): array
    {
        $engine = base_path('vendor/codemode/runner-process/bin/codemode-engine');

        return [
            'success' => [[], '/mcp/faults', 'const o = await tools.get_order({ order_id: 1137 }); return { id: o.id, status: o.status };',
                '{"ok":true,"result":{"id":1137,"status":"delivered"},"logs":[],"toolCalls":1}', 'interpreter'],
            'success, no value' => [[], '/mcp/faults', 'async function main() { return await tools.get_order({ order_id: 1137 }); }',
                '{"ok":true,"result":null,"logs":[],"toolCalls":0,"note":"The program returned no value. End it with return <answer>. The program defines main but never calls it. End it with return await main();"}', 'note, then the never-called hint'],
            'program error: runtime' => [[], '/mcp/faults', "const o = await tools.get_order({ order_id: 1137 });\nreturn o.customer.name;",
                '{"ok":false,"error":{"type":"runtime","message":"TypeError: Cannot read properties of undefined (reading \'name\') The last tool result (tools.get_order) was an object with keys ...', 'hints: shape, calls that ran'],
            'program error: tool (schema)' => [[], '/mcp/faults', 'return await tools.get_order({ order_id: "1137" });',
                '{"ok":false,"error":{"type":"tool","message":"tools.get_order did not run: its arguments do not match its schema. ...', 'the bridge refuses "1137" for an integer'],
            'program error: syntax, no code' => [[], '/mcp/faults', null,
                '{"ok":false,"error":{"type":"syntax","message":"The argument code is missing or is not a string. Put the JavaScript program in code.","line":null},"logs":[],"toolCalls":0}', 'no runner runs'],
            'program error: limit (source size)' => [[], '/mcp/faults', 'return 1; //'.str_repeat('x', 65536),
                '{"ok":false,"error":{"type":"limit","message":"Source limit exceeded: the program has 65548 bytes; a program can have at most 65536 bytes.","line":null},"logs":[],"toolCalls":0}', 'before the runner'],
            'unavailable: not_installed' => [['CODEMODE_RUNNER' => 'process', 'CODEMODE_PROCESS_BINARY' => '/nonexistent/codemode-engine'], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"not_installed","message":"The code runner is not installed on this server. Use execute_tools."},"toolCalls":0}', 'process runner, no engine at the path'],
            'unavailable: misconfigured' => [['CODEMODE_RUNNER' => 'sandbox', 'CODEMODE_SANDBOX_PROVIDER' => 'nerdctl'], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server. Use execute_tools."},"toolCalls":0}', 'sandbox runner, unknown provider'],
            'unavailable: misconfigured (enabled)' => [['CODEMODE_ENABLED' => 'yes'], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server. Use execute_tools."},"toolCalls":0}', 'CODEMODE_ENABLED=yes is not a boolean setting (rule 14.6)'],
            'unavailable: unreachable' => [['CODEMODE_RUNNER' => 'workerd', 'CODEMODE_WORKERD_URL' => 'http://127.0.0.1:9'], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"unreachable","message":"The code runner cannot be reached. Use execute_tools."},"toolCalls":0}', 'workerd runner, closed port'],
            'unavailable: auth' => [['CODEMODE_RUNNER' => 'workerd', 'CODEMODE_WORKERD_TOKEN' => 'wrong-token'], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"auth","message":"The code runner refused this server\'s credentials. Use execute_tools."},"toolCalls":0}', 'workerd runner, wrong token'],
            'unavailable: auth (cloudflare)' => [['CODEMODE_RUNNER' => 'cloudflare', 'CODEMODE_CLOUDFLARE_TOKEN' => str_repeat('0', 64)], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"auth","message":"The code runner refused this server\'s credentials. Use execute_tools."},"toolCalls":0}', 'cloudflare runner, wrong token of 64 characters'],
            'unavailable: capacity' => [['CODEMODE_RUNNER' => 'demo-capacity'], '/mcp/faults', 'return 1;',
                '{"ok":false,"error":{"type":"unavailable","reason":"capacity","message":"The code runner is over capacity. Try again later. Use execute_tools."},"toolCalls":0}', 'demo runner (no real runner gives capacity on demand)'],
            'unavailable: lost' => [['CODEMODE_RUNNER' => 'process'], '/mcp/faults', "await tools.get_order({ order_id: 1137 });\nawait tools.wait({ ms: 3000 });\nwhile (true) {}",
                '{"ok":false,"error":{"type":"unavailable","reason":"lost","message":"The code runner stopped during the program. Use execute_tools."},"toolCalls":2}', "process runner; the engine is killed (SIGKILL) 1.5 s after the request, during tools.wait (3 s); if the call returned early, the kill lands in the busy loop after it, which gives the same row: {$engine}"],
            'host: a tool call' => [[], '/mcp/faults', "await tools.get_order({ order_id: 1137 });\ntry { await tools.flaky({ boom: true }); } catch (e) { return 'caught'; }",
                '{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.flaky."},"toolCalls":2}', 'shouldRegister() throws during the call'],
            'host: the tool list' => [[], '/mcp/faults/broken', 'return 1;',
                '{"ok":false,"error":{"type":"host","message":"The server failed while it listed the tools."},"toolCalls":0}', 'two tools with one name'],
            'aborted' => [['CODEMODE_RUNNER' => 'demo-stop'], '/mcp/faults', "await tools.get_order({ order_id: 1137 });\nawait tools.get_order({ order_id: 1138 });\nreturn 1;",
                '{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":1}', 'demo runner: the interpreter, stopped at the second call'],
            'off' => [['CODEMODE_ENABLED' => 'false'], '/mcp/faults', 'return 1;',
                'tools/list: ...', 'CODEMODE_ENABLED=false: no execute_code in tools/list'],
        ];
    }

    public function handle(): int
    {
        Tooling::require();

        $cases = $this->cases();
        if (filled($this->option('only'))) {
            $cases = array_filter($cases, fn (string $name): bool => fnmatch((string) $this->option('only'), $name), ARRAY_FILTER_USE_KEY);
        }

        $rows = [];
        $failed = 0;
        foreach ($cases as $name => [$env, $route, $code, $expected, $note]) {
            $app = new ServedApp($env);
            $logFile = storage_path('logs/laravel.log');
            $logStart = file_exists($logFile) ? filesize($logFile) : 0;

            try {
                if ($name === 'off') {
                    $list = (new McpClient($route, $app->url))->send('tools/list');
                    $call = (new McpClient($route, $app->url))->executeCode($code);
                    $names = array_column($list->message['result']['tools'] ?? [], 'name');
                    $answer = 'tools/list: '.implode(', ', $names).'; tools/call execute_code: '.($call->message['error']['message'] ?? $call->text() ?? $call->protocolSummary());
                    $pass = ! in_array('execute_code', $names, true) && in_array('execute_tools', $names, true);
                    $ms = $call->ms;
                } else {
                    $call = $name === 'unavailable: lost' ? $this->killEngineDuringCall($app, $route, (string) $code) : (new McpClient($route, $app->url))->executeCode($code);
                    $answer = $call->text() ?? $call->protocolSummary();
                    $pass = str_ends_with($expected, '...') ? str_starts_with($answer, substr($expected, 0, -3)) : $answer === $expected;
                    $pass = $pass && $call->isError() === ($call->outcome() !== 'ok');
                    $ms = $call->ms;
                }
                $runs = $app->runs();
            } finally {
                $app->stop();
            }

            clearstatcache();
            $log = file_exists($logFile) ? (string) file_get_contents($logFile, false, null, $logStart) : '';
            preg_match_all('/^\[[^\]]+\] \w+\.(\w+): (.{0,300})/m', $log, $m, PREG_SET_ORDER);
            $reported = array_map(fn (array $x) => "{$x[1]}: {$x[2]}", $m);

            $failed += $pass ? 0 : 1;
            $rows[$name] = ['env' => $env, 'route' => $route, 'answer' => $answer, 'pass' => $pass, 'ms' => round($ms, 1), 'reported' => $reported, 'events' => $runs, 'note' => $note];

            $this->line(($pass ? '<info>PASS</info>' : '<error>FAIL</error>')." {$name} (".number_format($ms, 1).' ms) '.($env === [] ? '' : json_encode($env, JSON_UNESCAPED_SLASHES)));
            $this->line("     {$answer}");
            foreach ($reported as $line) {
                $this->line("     <comment>log</comment> {$line}");
            }
            foreach ($runs as $run) {
                $this->line('     <comment>event</comment> '.json_encode($run, JSON_UNESCAPED_SLASHES));
            }
        }

        file_put_contents(storage_path('app/failures.json'), json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info(count($rows).' cases, '.(count($rows) - $failed).' as expected. Wrote storage/app/failures.json');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Send the request with curl in the background, kill the engine of the
     * process runner while tools.wait runs (or, on a slow machine, in the
     * busy loop after it: rule 11.3 gives lost for both), and read the answer.
     */
    private function killEngineDuringCall(ServedApp $app, string $route, string $code): McpCall
    {
        $params = ['name' => 'execute_code', 'arguments' => ['code' => $code], '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) []]];
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => $params], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $curl = new Process(['curl', '-s', '-D', '-', $app->url.$route, '-H', 'Content-Type: application/json', '-H', 'Accept: application/json, text/event-stream',
            '-H', 'MCP-Protocol-Version: 2026-07-28', '-H', 'Mcp-Method: tools/call', '-H', 'Mcp-Name: execute_code', '--data-binary', $body]);
        $started = hrtime(true);
        $curl->start();
        usleep(1_500_000);
        (new Process(['pkill', '-KILL', '-f', base_path('vendor/codemode/runner-process/bin/codemode-engine')]))->run();
        $curl->wait();
        $ms = (hrtime(true) - $started) / 1e6;

        [$head, $content] = explode("\r\n\r\n", $curl->getOutput(), 2) + [1 => ''];
        preg_match('/^content-type:\s*(.+)$/im', $head, $type);
        preg_match('#^HTTP/\S+ (\d+)#', $head, $status);

        return McpCall::parse(1, (int) ($status[1] ?? 0), trim($type[1] ?? ''), $content, $ms);
    }
}
