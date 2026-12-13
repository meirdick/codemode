<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\McpCall;
use App\Demo\McpClient;
use App\Demo\Tooling;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('codemode:run
    {file : A JavaScript program file}
    {--runner= : A runner block of config/codemode.php (default: CODEMODE_RUNNER)}
    {--as= : Send it as this user (admin@example.com or support@example.com) to /mcp/shop/staff}
    {--url= : Send it to a running server, for example http://127.0.0.1:8000, not in process}
    {--now= : Pin the program clock with Carbon, for example 2026-12-01T00:00:00Z}')]
#[Description('Demo tool: send one program through tools/call execute_code and print the answer, the tool calls and the time')]
class CodeModeRun extends Command
{
    public function handle(): int
    {
        Tooling::require();

        $file = (string) $this->argument('file');
        $source = @file_get_contents($file);

        if (! is_string($source)) {
            $this->error("Cannot read {$file}.");

            return self::FAILURE;
        }

        $url = $this->option('url') ?: null;
        $runner = $this->option('runner') ?: null;

        if ($url !== null && $runner !== null) {
            $this->warn('--runner has no effect with --url: the server uses its own CODEMODE_RUNNER.');
        }

        if (filled($this->option('now'))) {
            Carbon::setTestNow(Carbon::parse((string) $this->option('now')));
        }

        [$path, $token] = ['/mcp/corpus', null];
        if (filled($this->option('as'))) {
            $user = User::where('email', $this->option('as'))->firstOrFail();
            $token = $user->createToken('codemode:run');
            $path = '/mcp/shop/staff';
        }

        try {
            $config = $url === null && $runner !== null ? ['codemode.default' => $runner] : [];
            $call = (new McpClient($path, $url, $token?->plainTextToken, $config))->executeCode($source);
        } finally {
            $token?->accessToken->delete();
        }

        $this->print($call, $url === null ? ($runner ?? (string) config('codemode.default')) : "the runner of {$url}", $path);

        return $call->outcome() === 'ok' ? self::SUCCESS : self::FAILURE;
    }

    private function print(McpCall $call, string $runner, string $path): void
    {
        $this->line("<info>runner</info>     {$runner}");
        $this->line("<info>route</info>      POST {$path}");
        $this->line('<info>time</info>       '.number_format($call->ms, 1).' ms (the whole MCP request)');
        $this->line("<info>outcome</info>    {$call->outcome()}");
        $this->line('<info>answer</info>     '.($call->text() ?? $call->protocolSummary()));

        if ($call->executed !== null) {
            $this->line('<info>tool calls</info> '.($call->executed->toolNames === [] ? 'none' : implode(', ', $call->executed->toolNames)));
            $this->line('<info>run</info>        '.number_format($call->executed->result->durationMs, 1).' ms in the runner, stats '.json_encode($call->executed->result->stats));
        }

        if ($call->failed !== null) {
            $this->line("<info>fault</info>      {$call->failed->reason->value}");
        }

        foreach ($call->causes as $cause) {
            $this->line("<comment>reported</comment>   {$cause}");
        }
    }
}
