<?php

declare(strict_types=1);

namespace CodeMode\Ai;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Events\InvokingTool;

/**
 * The config, the runner manager and the run path come from
 * codemode/laravel. This provider only tells a CodeMode tool which agent
 * calls it, so that the tool events of each nested call name that agent.
 */
class CodeModeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(InvokingTool::class, function (InvokingTool $event): void {
            if ($event->tool instanceof CodeMode) {
                $event->tool->invokedBy($event->toolInvocationId, $event->agent);
            }
        });
    }
}
