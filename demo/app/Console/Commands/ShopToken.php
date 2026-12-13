<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('shop:token {email : admin@example.com or support@example.com}')]
#[Description('Print a new Sanctum token for the staff MCP route /mcp/shop/staff')]
class ShopToken extends Command
{
    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No such user. Run: php artisan migrate --seed');

            return self::FAILURE;
        }

        $this->line($user->createToken('mcp')->plainTextToken);

        return self::SUCCESS;
    }
}
