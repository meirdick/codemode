<?php

declare(strict_types=1);

namespace App\Demo;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Demo tooling. This app under `php artisan serve` (one PHP worker), with
 * env values that override .env, for the HTTP passes of the demo commands.
 * Each run appends one JSON line to the run log (config demo.run_log).
 */
final class ServedApp
{
    private Process $process;

    public readonly string $url;

    public readonly string $runLog;

    /**
     * @param  array<string, string>  $env  for example ['CODEMODE_RUNNER' => 'process']
     */
    public function __construct(array $env = [], ?int $port = null)
    {
        $port ??= self::freePort();
        $this->url = "http://127.0.0.1:{$port}";
        $this->runLog = (string) tempnam(sys_get_temp_dir(), 'codemode-demo-runlog-');
        $this->process = new Process(
            [PHP_BINARY, base_path('artisan'), 'serve', '--no-reload', '--host=127.0.0.1', "--port={$port}"],
            base_path(),
            [...$env, 'DEMO_CODEMODE_RUN_LOG' => $this->runLog],
            null,
            null,
        );
        $this->process->start();

        $deadline = microtime(true) + 20;
        while (microtime(true) < $deadline) {
            $curl = curl_init($this->url.'/up');
            curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => 1000]);
            curl_exec($curl);
            if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200) {
                return;
            }
            if (! $this->process->isRunning()) {
                break;
            }
            usleep(100_000);
        }

        $this->stop();

        throw new RuntimeException("php artisan serve did not answer on {$this->url}: ".$this->process->getErrorOutput().$this->process->getOutput());
    }

    public static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) strrchr((string) $name, ':'), 1);
    }

    /** The run log lines since the last call. @return list<array<string, mixed>> */
    public function runs(): array
    {
        $lines = file_exists($this->runLog) ? file($this->runLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        file_put_contents($this->runLog, '');

        return array_values(array_map(fn (string $line) => json_decode($line, true), $lines ?: []));
    }

    public function stop(): void
    {
        if ($this->process->isRunning()) {
            $this->process->stop(5, SIGTERM);
        }
        @unlink($this->runLog);
    }

    public function __destruct()
    {
        $this->stop();
    }
}
