<?php

declare(strict_types=1);

namespace CodeMode;

/**
 * The type of a program error (SPEC.md section 7).
 */
enum ErrorType: string
{
    case Syntax = 'syntax';
    case Unsupported = 'unsupported';
    case Runtime = 'runtime';
    case Tool = 'tool';
    case Limit = 'limit';
}
