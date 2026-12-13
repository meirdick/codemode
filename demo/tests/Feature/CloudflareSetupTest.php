<?php

// codemode:install cloudflare and vendor/bin/codemode-cloudflare-deploy of the
// installed packages, on a scratch copy of this app: its own .env, storage and
// bootstrap/cache; app code, config, routes and vendor are links to this app.
// A fake Worker (a local HTTP server on a free high port) and a fake wrangler
// take the place of Cloudflare. No test calls Cloudflare, and the .env of this
// app is never read or written.

use Illuminate\Filesystem\Filesystem;

/** A scratch app. Its .env comes from .env.example with a new APP_KEY. */
function cfScratchApp(): string
{
    $demo = dirname(__DIR__, 2);
    $dir = sys_get_temp_dir().'/cf'.bin2hex(random_bytes(4));
    foreach (['bootstrap/cache', 'storage/logs', 'storage/framework/cache/data', 'storage/framework/views', 'database', 'fake'] as $sub) {
        mkdir("{$dir}/{$sub}", 0700, true);
    }
    foreach (['app', 'config', 'routes', 'resources', 'vendor'] as $link) {
        symlink("{$demo}/{$link}", "{$dir}/{$link}");
    }
    foreach (['artisan', 'composer.json', 'bootstrap/app.php', 'bootstrap/providers.php'] as $file) {
        copy("{$demo}/{$file}", "{$dir}/{$file}");
    }
    $env = (string) file_get_contents("{$demo}/.env.example");
    $env = str_replace("APP_KEY=\n", 'APP_KEY=base64:'.base64_encode(random_bytes(32))."\n", $env);
    file_put_contents("{$dir}/.env", $env);
    chmod("{$dir}/.env", 0644);
    $GLOBALS['cfScratchApps'][] = $dir;

    return $dir;
}

/**
 * Runs a command of the scratch app to its end. Output goes to a file: a
 * full pipe would block the child.
 *
 * @param  list<string>  $command
 * @param  array<string, string>  $env
 * @return array{int, string}
 */
function cfInScratch(string $dir, array $command, array $env = []): array
{
    $base = ['APP_ENV' => 'local', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'single'];
    foreach (['PATH', 'HOME', 'LANG', 'TMPDIR'] as $name) {
        if (is_string($value = getenv($name))) {
            $base[$name] = $value;
        }
    }
    $out = "{$dir}/fake/out.txt";
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $out, 'a']], $pipes, $dir, [...$base, ...$env]);
    $status = proc_close($process);

    return [$status, (string) file_get_contents($out)];
}

/** A fake loader Worker on a free high port (never 8787): GET /health only. */
function cfFakeWorker(string $dir, string $token): string
{
    do {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($server, false);
        fclose($server);
        $port = (int) substr($name, strrpos($name, ':') + 1);
    } while ($port === 8787 || $port < 1024);
    file_put_contents("{$dir}/fake/worker.php", <<<'PHP'
        <?php
        if (($_SERVER['REQUEST_URI'] ?? '') !== '/health') { http_response_code(404); return true; }
        if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer '.getenv('FAKE_TOKEN')) { http_response_code(401); echo 'unauthorized'; return true; }
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'version' => 'loader-4/harness-4', 'lastExit' => null, 'cap' => ['day' => gmdate('Y-m-d'), 'count' => 5, 'cap' => 300]]);
        return true;
        PHP);
    $proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", "{$dir}/fake/worker.php"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PATH' => (string) getenv('PATH'), 'FAKE_TOKEN' => $token]);
    $GLOBALS['cfWorkers'][] = $proc;
    $until = microtime(true) + 5;
    while (microtime(true) < $until) {
        $ch = curl_init("http://127.0.0.1:{$port}/ready");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT_MS => 200]);
        if (curl_exec($ch) !== false) {
            break;
        }
        usleep(20_000);
    }

    return "http://127.0.0.1:{$port}";
}

/** Sets the two blank lines of .env.example. */
function cfSetEnv(string $dir, string $url, string $token): void
{
    $env = (string) file_get_contents("{$dir}/.env");
    $env = str_replace(["\nCODEMODE_CLOUDFLARE_URL=\n", "\nCODEMODE_CLOUDFLARE_TOKEN=\n"], ["\nCODEMODE_CLOUDFLARE_URL={$url}\n", "\nCODEMODE_CLOUDFLARE_TOKEN={$token}\n"], $env, $count);
    expect($count)->toBe(2);
    file_put_contents("{$dir}/.env", $env);
}

/** Files under the folders where wrangler writes .wrangler/ next to its config. */
function cfWranglerFiles(): array
{
    $files = [];
    foreach (['runner-cloudflare/worker', 'runner-workerd/worker'] as $sub) {
        $root = dirname(__DIR__, 2).'/vendor/codemode/'.$sub;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $files[(string) $file] = $file->getMTime();
        }
    }
    ksort($files);

    return $files;
}

afterEach(function () {
    foreach ($GLOBALS['cfWorkers'] ?? [] as $proc) {
        proc_terminate($proc, 9);
        proc_close($proc);
    }
    foreach ($GLOBALS['cfScratchApps'] ?? [] as $dir) {
        (new Filesystem)->deleteDirectory($dir);
    }
    $GLOBALS['cfWorkers'] = [];
    $GLOBALS['cfScratchApps'] = [];
});

it('checks the Worker of the env file with one GET /health, and writes CODEMODE_RUNNER', function () {
    $dir = cfScratchApp();
    $token = str_repeat('a', 64);
    $url = cfFakeWorker($dir, $token);
    cfSetEnv($dir, $url, $token);

    [$status, $out] = cfInScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'cloudflare', '--no-interaction']);

    expect($status)->toBe(0, $out)
        ->and($out)->toContain('loader-4/harness-4')
        ->and($out)->toContain('5 of 300')
        ->and($out)->not->toContain($token)
        ->and((string) file_get_contents("{$dir}/.env"))->toContain("\nCODEMODE_RUNNER=cloudflare\n");
});

it('exits 1 on a token that the Worker refuses, and writes no CODEMODE_RUNNER', function () {
    $dir = cfScratchApp();
    $url = cfFakeWorker($dir, str_repeat('a', 64));
    cfSetEnv($dir, $url, str_repeat('b', 64));
    $before = (string) file_get_contents("{$dir}/.env");

    [$status, $out] = cfInScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'cloudflare', '--no-interaction']);

    expect($status)->toBe(1, $out)
        ->and($out)->toContain('The Worker refuses the token (HTTP 401)')
        ->and((string) file_get_contents("{$dir}/.env"))->toBe($before);
});

it('does not deploy with no terminal: it prints the command and exits 1, as the runner is not installed', function () {
    $dir = cfScratchApp();
    $before = (string) file_get_contents("{$dir}/.env");

    [$status, $out] = cfInScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'cloudflare']);

    expect($status)->toBe(1, $out)
        ->and($out)->toContain('The Worker is not deployed')
        ->and($out)->toContain('does not deploy')
        ->and($out)->toContain('vendor/bin/codemode-cloudflare-deploy --name codemode-runner --env-file')
        ->and((string) file_get_contents("{$dir}/.env"))->toBe($before);
});

it('deploys with the script of the package from a temp copy, writes nothing in vendor, and keeps the mode of .env', function () {
    $dir = cfScratchApp();
    $fake = realpath(dirname(__DIR__, 2).'/vendor/codemode/runner-cloudflare/tests/Unit/fixtures/fake-wrangler');
    if ($fake === false) {
        $this->markTestSkipped('the fake wrangler of codemode/runner-cloudflare is not in vendor (not a path repository)');
    }
    $before = cfWranglerFiles();

    [$status, $out] = cfInScratch($dir, ['vendor/bin/codemode-cloudflare-deploy', '--name', 'codemode-demo-test', '--env-file', "{$dir}/.env"], [
        'WRANGLER' => "bash {$fake}",
        'CLOUDFLARE_ACCOUNT_ID' => '0123456789abcdef0123456789abcdef',
        'FAKE_DIR' => "{$dir}/fake",
    ]);
    clearstatcache();
    $env = (string) file_get_contents("{$dir}/.env");

    expect($status)->toBe(0, $out)
        ->and($out)->toContain('daily cap: 1000 ')
        ->and($out)->not->toContain('0123456789abcdef0123456789abcdef')
        ->and($env)->toContain("\nCODEMODE_CLOUDFLARE_URL=https://codemode-demo-test.fake-sub.workers.dev\n")
        ->and($env)->toContain("\nCODEMODE_CLOUDFLARE_WORKER=codemode-demo-test\n")
        ->and(fileperms("{$dir}/.env") & 0777)->toBe(0644)
        ->and(cfWranglerFiles())->toBe($before);
});
