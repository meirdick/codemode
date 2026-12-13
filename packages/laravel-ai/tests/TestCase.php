<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests;

use CodeMode\Ai\CodeModeServiceProvider;
use CodeMode\Laravel\CodeModeServiceProvider as SharedServiceProvider;
use Laravel\Ai\AiServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            SharedServiceProvider::class,
            CodeModeServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('ai.providers.anthropic.key', 'test-key');
        $app['config']->set('ai.conversations.generate_title', false);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../vendor/laravel/ai/database/migrations');
    }
}
