<?php

// codemode:install workerd and codemode:start with a real workerd, on a scratch
// copy of this app: its own .env, storage and bootstrap/cache; app code, config,
// routes and vendor are links to this app. The .env of this app is never read
// or written by the commands of these tests.

use CodeMode\Workerd\Sidecar;
use CodeMode\Workerd\WorkerdBinary;
use Illuminate\Filesystem\Filesystem;

/**
 * A scratch app. Its .env comes from .env.example with a new APP_KEY.
 */
function scratchApp(): string
{
    $demo = dirname(__DIR__, 2);
    // A short name: the unix socket path under storage must fit in 107 bytes.
    // When TMPDIR is too long for that, the app goes to .cache of this app (git ignores it).
    $base = sys_get_temp_dir();
    if (strlen($base.'/cs000000/storage/codemode/workerd.sock') > 107) {
        $base = "{$demo}/.cache";
        if (! is_dir($base)) {
            mkdir($base, 0700, true);
        }
    }
    $dir = $base.'/cs'.bin2hex(random_bytes(3));
    mkdir("{$dir}/bootstrap/cache", 0700, true);
    mkdir("{$dir}/storage/logs", 0700, true);
    mkdir("{$dir}/storage/framework/cache/data", 0700, true);
    mkdir("{$dir}/storage/framework/views", 0700, true);
    mkdir("{$dir}/database", 0700, true);
    foreach (['app', 'config', 'routes', 'resources', 'vendor'] as $link) {
        symlink("{$demo}/{$link}", "{$dir}/{$link}");
    }
    foreach (['artisan', 'composer.json', 'bootstrap/app.php', 'bootstrap/providers.php'] as $file) {
        copy("{$demo}/{$file}", "{$dir}/{$file}");
    }
    $env = (string) file_get_contents("{$demo}/.env.example");
    $env = str_replace("APP_KEY=\n", 'APP_KEY=base64:'.base64_encode(random_bytes(32))."\n", $env);
    file_put_contents("{$dir}/.env", $env);
    file_put_contents("{$dir}/run.php", <<<'PHP'
        <?php
        // One program on the default runner of the app.
        require __DIR__.'/vendor/autoload.php';
        $app = require __DIR__.'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $result = CodeMode\Laravel\Facades\Runner::runner()->run('const xs = [1, 2, 3]; return xs.map((x) => x * 2);', new CodeMode\Laravel\Console\EmptyBridge);
        echo config('codemode.default'), ' ', $result->ok ? $result->json : 'error '.json_encode($result->error), "\n";
        PHP);
    $GLOBALS['codemodeScratchApps'][] = $dir;

    return $dir;
}

/**
 * The environment of a child: no value of this app's .env reaches the
 * scratch app.
 *
 * @return array<string, string>
 */
function scratchEnv(): array
{
    $env = ['APP_ENV' => 'local', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'single'];
    foreach (['PATH', 'HOME', 'LANG', 'TMPDIR', 'XDG_CACHE_HOME', 'WORKERD_BIN'] as $name) {
        if (is_string($value = getenv($name))) {
            $env[$name] = $value;
        }
    }

    return $env;
}

/**
 * Runs a command of the scratch app to its end.
 *
 * @param  list<string>  $command
 * @return array{int, string}
 */
function inScratch(string $dir, array $command): array
{
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $dir, scratchEnv());
    $out = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    return [proc_close($process), $out];
}

/**
 * Starts php artisan codemode:start and waits for the ready line.
 *
 * @param  list<string>  $flags
 * @return array{process: resource, pipes: array<int, resource>, pid: int, out: string}
 */
function startInScratch(string $dir, array $flags = []): array
{
    $process = proc_open([PHP_BINARY, 'artisan', 'codemode:start', ...$flags], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $dir, scratchEnv());
    $pid = proc_get_status($process)['pid'];
    stream_set_blocking($pipes[1], false);
    $out = '';
    $until = microtime(true) + 30;
    while (microtime(true) < $until && ! str_contains($out, 'ready ') && proc_get_status($process)['running']) {
        $out .= (string) stream_get_contents($pipes[1]);
        usleep(50_000);
    }
    $out .= (string) stream_get_contents($pipes[1]);
    $GLOBALS['codemodeScratchPids'][] = $pid;

    return ['process' => $process, 'pipes' => $pipes, 'pid' => $pid, 'out' => $out];
}

/** The pids below $pid (Linux). */
function pidsBelow(int $pid): array
{
    $found = [];
    $queue = [$pid];
    while ($queue !== []) {
        $p = array_shift($queue);
        $children = trim((string) @file_get_contents("/proc/{$p}/task/{$p}/children"));
        foreach ($children === '' ? [] : explode(' ', $children) as $child) {
            $found[] = (int) $child;
            $queue[] = (int) $child;
        }
    }

    return $found;
}

function isWorkerd(int $pid): bool
{
    $exe = @readlink("/proc/{$pid}/exe");

    return $exe !== false && basename($exe) === 'workerd';
}

/** True when each pid is gone or a zombie, waiting up to 10 s. */
function allGone(array $pids): bool
{
    $until = microtime(true) + 10;
    do {
        $alive = array_filter($pids, function (int $pid): bool {
            $stat = @file_get_contents("/proc/{$pid}/stat");

            return $stat !== false && preg_match('/^\d+ \(.*\) Z /', $stat) !== 1;
        });
        if ($alive === []) {
            return true;
        }
        usleep(50_000);
    } while (microtime(true) < $until);

    return false;
}

/**
 * The state dirs of the sidecars of a scratch app: each holds a config with
 * the token. The watchdog of the sidecar removes the dir when the sidecar dies.
 *
 * @return list<string>
 */
function stateDirsOf(string $dir): array
{
    clearstatcache();
    $found = [];
    foreach (glob(sys_get_temp_dir().'/codemode-workerd-*/config.capnp') ?: [] as $config) {
        if (str_contains((string) @file_get_contents($config), "{$dir}/storage/codemode/workerd.sock")) {
            $found[] = dirname($config);
        }
    }

    return $found;
}

/** True when no state dir of the scratch app is left, waiting up to 10 s. */
function noStateDir(string $dir): bool
{
    $until = microtime(true) + 10;
    while (stateDirsOf($dir) !== []) {
        if (microtime(true) > $until) {
            return false;
        }
        usleep(50_000);
    }

    return true;
}

/**
 * The files and directories that a process has open, outside the state dir
 * of the sidecar. /dev/null and / are fine (Linux).
 *
 * @return list<string>
 */
function openFiles(int $pid): array
{
    $state = sys_get_temp_dir().'/codemode-workerd-';

    return array_values(array_filter(
        array_map(fn (string $fd) => (string) @readlink($fd), glob("/proc/{$pid}/fd/*") ?: []),
        fn (string $target) => str_starts_with($target, '/') && ! in_array($target, ['/', '/dev/null'], true) && ! str_starts_with($target, $state),
    ));
}

/** Can bwrap run workerd on this host? */
function bwrapRuns(): bool
{
    static $runs = null;

    return $runs ??= Sidecar::bwrapCheck((string) WorkerdBinary::find()) === null;
}

/** A free TCP port on 127.0.0.1 that nothing serves. */
function freePort(): int
{
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $name = (string) stream_socket_get_name($server, false);
    fclose($server);

    return (int) substr($name, strrpos($name, ':') + 1);
}

function envLine(string $dir, string $name): ?string
{
    return preg_match('/^'.$name.'=(.*)$/m', (string) file_get_contents("{$dir}/.env"), $m) === 1 ? $m[1] : null;
}

beforeEach(function () {
    if (WorkerdBinary::find() === null) {
        $this->markTestSkipped('workerd is not installed. Run: vendor/bin/codemode-workerd --install');
    }
    if (! is_dir('/proc') || ! function_exists('pcntl_exec')) {
        $this->markTestSkipped('needs Linux /proc and ext-pcntl');
    }
});

afterEach(function () {
    // The sidecar of a failed test. Stop only a process that this test started:
    // the pid must still run a command of its scratch app. Only the sidecar gets
    // the signal; its watchdog then stops workerd and removes the state dir.
    foreach ($GLOBALS['codemodeScratchPids'] ?? [] as $pid) {
        $cwd = @readlink("/proc/{$pid}/cwd");
        $ours = $cwd !== false && in_array($cwd, array_map('realpath', $GLOBALS['codemodeScratchApps'] ?? []), true);
        if ($ours) {
            $below = pidsBelow($pid);
            @posix_kill($pid, SIGTERM);
            if (! allGone([$pid])) {
                @posix_kill($pid, SIGKILL);
            }
            allGone($below);
        }
    }
    foreach ($GLOBALS['codemodeScratchApps'] ?? [] as $dir) {
        (new Filesystem)->deleteDirectory($dir);
    }
    $GLOBALS['codemodeScratchPids'] = [];
    $GLOBALS['codemodeScratchApps'] = [];
});

it('installs workerd on a scratch env file, starts the sidecar after config:cache, runs a program, and stops on SIGTERM', function () {
    $dir = scratchApp();
    // The default: bwrap on when it can run. Elsewhere, the socket and --no-bwrap.
    $flags = bwrapRuns() ? [] : ['--socket', '--no-bwrap'];

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', ...$flags, '--no-interaction']);
    $token = (string) envLine($dir, 'CODEMODE_WORKERD_TOKEN');
    expect($status)->toBe(0, $out)
        ->and($out)->toContain('Next step: php artisan codemode:start')
        ->and(strlen($token))->toBe(64)
        ->and($out)->not->toContain($token)
        ->and(envLine($dir, 'CODEMODE_RUNNER'))->toBe('workerd')
        ->and(envLine($dir, 'CODEMODE_WORKERD_URL'))->toBe("unix://{$dir}/storage/codemode/workerd.sock")
        ->and(envLine($dir, 'CODEMODE_WORKERD_BWRAP'))->toBe(bwrapRuns() ? 'true' : 'false');

    // A second run changes nothing.
    $before = file_get_contents("{$dir}/.env");
    [$status] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', ...$flags, '--no-interaction']);
    expect($status)->toBe(0)->and(file_get_contents("{$dir}/.env"))->toBe($before);

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'config:cache']);
    expect($status)->toBe(0, $out);

    $start = startInScratch($dir);
    expect($start['out'])->toContain("ready unix://{$dir}/storage/codemode/workerd.sock workerd ")
        ->and($start['out'])->toContain(bwrapRuns() ? 'bwrap is on (CODEMODE_WORKERD_BWRAP=true).' : 'bwrap is off (CODEMODE_WORKERD_BWRAP=false)');

    // The sidecar took the place of artisan: same pid, and the token is not in argv.
    $cmdline = str_replace("\0", ' ', (string) file_get_contents("/proc/{$start['pid']}/cmdline"));
    $below = pidsBelow($start['pid']);
    $workerd = array_values(array_filter($below, 'isWorkerd'));
    expect($cmdline)->toContain('codemode-workerd')
        ->and($cmdline)->not->toContain($token)
        ->and($workerd)->toHaveCount(1)
        ->and(stateDirsOf($dir))->toHaveCount(1)
        // workerd holds no file of the app: not artisan, not a log of storage.
        ->and(openFiles($workerd[0]))->toBe([]);

    // The sidecar gets only the environment names it needs: no value of the app's .env.
    $environ = (string) file_get_contents("/proc/{$start['pid']}/environ");
    $names = array_map(fn (string $kv) => strstr($kv, '=', true), array_filter(explode("\0", $environ)));
    expect($names)->not->toContain('APP_KEY')
        ->and($names)->not->toContain('DB_CONNECTION')
        ->and($names)->toContain('CODEMODE_WORKERD_TOKEN');

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'run.php']);
    expect(trim($out))->toBe('workerd [2,4,6]');

    posix_kill($start['pid'], SIGTERM);
    $until = microtime(true) + 10;
    while (microtime(true) < $until && proc_get_status($start['process'])['running']) {
        usleep(50_000);
    }
    $last = proc_get_status($start['process']);
    fclose($start['pipes'][1]);
    proc_close($start['process']);

    expect($last['running'])->toBeFalse()
        ->and($last['exitcode'])->toBe(0)
        ->and(allGone([$start['pid'], ...$below]))->toBeTrue()
        ->and(noStateDir($dir))->toBeTrue()
        ->and(file_exists("{$dir}/storage/codemode/workerd.sock"))->toBeFalse();
});

it('leaves no sidecar and no workerd after kill -9 of the artisan process', function () {
    $dir = scratchApp();
    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', '--socket', '--no-bwrap', '--no-interaction']);
    expect($status)->toBe(0, $out);

    $start = startInScratch($dir);
    expect($start['out'])->toContain('ready unix://');
    $below = pidsBelow($start['pid']);
    expect(array_filter($below, 'isWorkerd'))->toHaveCount(1)
        ->and(stateDirsOf($dir))->toHaveCount(1);

    posix_kill($start['pid'], SIGKILL);
    fclose($start['pipes'][1]);
    proc_close($start['process']);

    expect(allGone([$start['pid'], ...$below]))->toBeTrue()
        ->and(noStateDir($dir))->toBeTrue();
});

it('refuses to start when the socket is already served', function () {
    $dir = scratchApp();
    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', '--socket', '--no-bwrap', '--no-interaction']);
    expect($status)->toBe(0, $out);

    $first = startInScratch($dir);
    expect($first['out'])->toContain('ready unix://');

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:start']);
    expect($status)->toBe(1)
        ->and($out)->toContain("Something already listens on unix://{$dir}/storage/codemode/workerd.sock.");

    posix_kill($first['pid'], SIGTERM);
    fclose($first['pipes'][1]);
    expect(proc_close($first['process']))->toBe(0);
});

it('lets only one of two codemode:start runs at the same moment serve the socket', function () {
    $dir = scratchApp();
    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', '--socket', '--no-bwrap', '--no-interaction']);
    expect($status)->toBe(0, $out);

    $runs = [];
    foreach ([1, 2] as $i) {
        $process = proc_open([PHP_BINARY, 'artisan', 'codemode:start'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $dir, scratchEnv());
        stream_set_blocking($pipes[1], false);
        $GLOBALS['codemodeScratchPids'][] = proc_get_status($process)['pid'];
        $runs[] = ['process' => $process, 'pipe' => $pipes[1], 'out' => ''];
    }

    // Wait until one is ready and the other has ended.
    $until = microtime(true) + 30;
    do {
        usleep(50_000);
        foreach ($runs as &$run) {
            $run['out'] .= (string) stream_get_contents($run['pipe']);
            $run['status'] = proc_get_status($run['process']);
        }
        unset($run);
        $ready = array_filter($runs, fn (array $r) => str_contains($r['out'], 'ready '));
        $ended = array_filter($runs, fn (array $r) => ! $r['status']['running']);
    } while (microtime(true) < $until && (count($ready) < 1 || count($ended) < 1));

    expect($ready)->toHaveCount(1)->and($ended)->toHaveCount(1);
    $loser = array_values($ended)[0];
    expect($loser['status']['exitcode'])->toBe(1)
        ->and($loser['out'])->toContain('The URL of the sidecar is already served.');

    $winner = array_values($ready)[0];
    $pid = $winner['status']['pid'];
    $below = pidsBelow($pid);
    posix_kill($pid, SIGTERM);
    foreach ($runs as $run) {
        fclose($run['pipe']);
    }
    foreach ($runs as $run) {
        proc_close($run['process']);
    }
    expect(allGone([$pid, ...$below]))->toBeTrue()
        ->and(noStateDir($dir))->toBeTrue();
});

it('turns bwrap on by default when it can run, and starts workerd in bwrap on the unix socket', function () {
    if (! bwrapRuns()) {
        $this->markTestSkipped('bwrap cannot run workerd on this host.');
    }
    $dir = scratchApp();
    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', '--no-interaction']);
    expect($status)->toBe(0, $out)
        ->and($out)->toContain('bwrap is on: codemode:start runs workerd in bwrap')
        ->and(envLine($dir, 'CODEMODE_WORKERD_BWRAP'))->toBe('true');

    $start = startInScratch($dir);
    expect($start['out'])->toContain('bwrap is on (CODEMODE_WORKERD_BWRAP=true).')->toContain('ready unix://');

    [, $out] = inScratch($dir, [PHP_BINARY, 'run.php']);
    expect(trim($out))->toBe('workerd [2,4,6]');

    $below = pidsBelow($start['pid']);
    $workerd = array_values(array_filter($below, 'isWorkerd'));
    // workerd in bwrap holds no file of the app.
    expect($workerd)->toHaveCount(1)->and(openFiles($workerd[0]))->toBe([]);

    posix_kill($start['pid'], SIGTERM);
    fclose($start['pipes'][1]);
    expect(proc_close($start['process']))->toBe(0)
        ->and(allGone([$start['pid'], ...$below]))->toBeTrue();
});

it('keeps a TCP URL of the env file: the install fails with no terminal, --no-bwrap passes, and --bwrap refuses the URL', function () {
    $dir = scratchApp();
    $url = 'http://127.0.0.1:'.freePort();
    file_put_contents("{$dir}/.env", str_replace("CODEMODE_WORKERD_URL=\n", "CODEMODE_WORKERD_URL={$url}\n", (string) file_get_contents("{$dir}/.env")));

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', '--no-interaction']);
    expect($status)->toBe(1, $out)
        ->and($out)->toContain("CODEMODE_WORKERD_URL is a TCP URL ({$url})")
        ->and($out)->toContain('--no-bwrap')
        ->and(envLine($dir, 'CODEMODE_WORKERD_BWRAP'))->toBe('');

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:install', 'workerd', '--no-bwrap', '--no-interaction']);
    expect($status)->toBe(0, $out)
        ->and(envLine($dir, 'CODEMODE_WORKERD_URL'))->toBe($url)
        ->and(envLine($dir, 'CODEMODE_WORKERD_BWRAP'))->toBe('false');

    [$status, $out] = inScratch($dir, [PHP_BINARY, 'artisan', 'codemode:start', '--bwrap']);
    expect($status)->toBe(1)
        ->and($out)->toContain("CODEMODE_WORKERD_URL=unix://{$dir}/storage/codemode/workerd.sock");
});
