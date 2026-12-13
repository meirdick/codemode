<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class Weather implements Tool
{
    public function description(): string
    {
        return 'Get the weather of a city as text.';
    }

    public function handle(Request $request): string
    {
        $request->validate(['city' => 'required|string|min:2']);

        return "Sunny in {$request['city']}";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'city' => $schema->string()->required(),
        ];
    }
}
