<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Two staff users of the demo shop. Get an MCP token for one with
     * `php artisan shop:token admin@example.com`.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Ada Admin',
            'email' => 'admin@example.com',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'name' => 'Sam Support',
            'email' => 'support@example.com',
            'is_admin' => false,
        ]);
    }
}
