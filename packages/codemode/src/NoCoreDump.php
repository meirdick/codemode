<?php

declare(strict_types=1);

namespace CodeMode;

/**
 * Turns core dumps off for a test process, a script, and the children they
 * start. A core is a copy of the memory of a process, and that memory can
 * hold tool results, so no runner and no helper may leave one (README.md,
 * "No core dumps").
 *
 * The core limit is set to exactly 1 byte. Linux then skips the core also
 * when core_pattern is a pipe (systemd-coredump): no core file and no
 * crash report. A limit of 0, or `ulimit -c 1` (512 bytes in sh), does not
 * stop the pipe: systemd-coredump still starts and logs the crash. On other
 * systems a limit of 1 byte gives no usable core either.
 */
final class NoCoreDump
{
    /** The shell code that sets the core limit of the shell itself; a command follows it. */
    public const SHELL = 'prlimit --pid $$ --core=1: >/dev/null 2>&1 || ulimit -S -c 0 2>/dev/null;';

    /**
     * Set the soft core limit of this process to 1 byte. Each child that it
     * starts later inherits the limit, also across exec. Returns false when
     * PHP has no posix extension or the system refuses the limit.
     */
    public static function apply(): bool
    {
        if (! function_exists('posix_setrlimit') || ! defined('POSIX_RLIMIT_CORE')) {
            return false;
        }
        $limits = posix_getrlimit();
        $hard = $limits['hard core'] ?? 'unlimited';
        $hard = $hard === 'unlimited' ? (defined('POSIX_RLIMIT_INFINITY') ? POSIX_RLIMIT_INFINITY : -1) : (int) $hard;
        if ($hard === 0) {
            // A hard limit of 0 cannot go up to 1; the system then makes no core file anyway.
            return false;
        }

        return posix_setrlimit(POSIX_RLIMIT_CORE, 1, $hard);
    }

    /**
     * A command for proc_open() that starts the program with a core limit of
     * 1 byte, for a caller that must not change its own limit. A POSIX shell
     * sets its own soft limit with prlimit(1) and then becomes the program
     * (exec), so the pid and the exit status are the program's. Without
     * prlimit it sets a limit of 0: `ulimit` counts blocks of 512 or 1024
     * bytes and cannot set 1 byte. The program gets the same arguments. On
     * Windows the command is returned as it is.
     *
     * @param  list<string>  $command
     * @return list<string>
     */
    public static function command(array $command): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $command;
        }

        return ['/bin/sh', '-c', self::SHELL.' exec "$@"', 'sh', ...$command];
    }
}
