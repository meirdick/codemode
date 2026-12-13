<?php

declare(strict_types=1);

use CodeMode\NoCoreDump;

/**
 * Run PHP code in a child whose soft core limit is as high as the hard
 * limit allows, so the result does not come from the limit of this test
 * process. Returns the stdout of the child.
 */
function inChildWithCores(string $code): string
{
    $autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
    $process = proc_open(
        ['/bin/sh', '-c', 'ulimit -S -c "$(ulimit -H -c)"; exec "$@"', 'sh', PHP_BINARY, '-r', 'require $argv[1]; '.$code, '--', $autoload],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    expect(proc_close($process))->toBe(0, $err);

    return $out;
}

/** The soft core limit in a line of /proc/<pid>/limits. */
function softCoreLimit(string $limits): string
{
    expect(preg_match('/^Max core file size\s+(\S+)/m', $limits, $m))->toBe(1, $limits);

    return $m[1];
}

it('sets a core limit of 1 byte on this process, and a child inherits it', function (): void {
    $before = inChildWithCores('echo file_get_contents("/proc/self/limits");');
    $after = inChildWithCores('var_dump(CodeMode\NoCoreDump::apply()); echo shell_exec("cat /proc/self/limits");');

    expect(softCoreLimit($before))->not->toBe('1')
        ->and($after)->toStartWith('bool(true)')
        ->and(softCoreLimit($after))->toBe('1');
})->skip(! is_file('/proc/self/limits'), 'needs Linux /proc');

it('starts a child with a core limit of 1 byte', function (): void {
    $code = '$p = proc_open(CodeMode\NoCoreDump::command(["cat", "/proc/self/limits"]), [1 => ["pipe", "w"]], $pipes);'
        .' echo stream_get_contents($pipes[1]); proc_close($p);';

    expect(softCoreLimit(inChildWithCores($code)))->toBe('1');
})->skip(! is_file('/proc/self/limits'), 'needs Linux /proc');

it('keeps the program and its arguments of a wrapped command', function (): void {
    $p = proc_open(NoCoreDump::command(['printf', '%s|', 'a b', '$HOME', "it's"]), [1 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    proc_close($p);

    expect($out)->toBe("a b|\$HOME|it's|");
})->skip(PHP_OS_FAMILY === 'Windows', 'needs a POSIX shell');
