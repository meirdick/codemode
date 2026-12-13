<?php

declare(strict_types=1);

namespace CodeMode\Exceptions;

use RuntimeException;

/**
 * One tool call failed in the host. The program sees a rejected promise
 * whose Error has this message (SPEC.md rule 4.5).
 */
class ToolCallFailed extends RuntimeException {}
