<?php

declare(strict_types=1);

namespace CodeMode;

/**
 * The reason of a runner fault (SPEC.md section 11).
 */
enum RunnerFault: string
{
    case NotInstalled = 'not_installed';
    case Misconfigured = 'misconfigured';
    case Unreachable = 'unreachable';
    case Auth = 'auth';
    case Capacity = 'capacity';
    case Lost = 'lost';
}
