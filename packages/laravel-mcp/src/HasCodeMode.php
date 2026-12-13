<?php

declare(strict_types=1);

namespace CodeMode\Mcp;

use CodeMode\Mcp\Methods\CallTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Methods\CallTool as BaseCallTool;

/**
 * Reads the CodeMode::class key of the server's $tools (SPEC.md rule 14.34).
 *
 * The trait hooks start(), after boot(): tools that boot() adds are in the
 * groups too, and the boot() method of the server stays free. It also sets
 * the tools/call method to CodeMode\Mcp\Methods\CallTool, which tells a
 * direct call of a catalog tool where to call it, unless the server set
 * its own tools/call method. A server that overrides start() itself writes
 * these two lines at the end of boot():
 *
 *     $this->tools = CodeMode::rewrite($this->tools);
 *     $this->addMethod('tools/call', \CodeMode\Mcp\Methods\CallTool::class);
 *
 * @mixin Server
 */
trait HasCodeMode
{
    public function start(): void
    {
        parent::start();

        $this->tools = CodeMode::rewrite($this->tools);

        // A direct call of a catalog tool gets the place to call it (Q10).
        if (($this->methods['tools/call'] ?? null) === BaseCallTool::class) {
            $this->addMethod('tools/call', CallTool::class);
        }
    }
}
