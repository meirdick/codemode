<?php

namespace App\Providers;

use App\Models\User;
use App\Shop\ShopData;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The demo shop: one in-memory copy of database/data/shop.json for each request.
        $this->app->singleton(ShopData::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Staff who may refund and change orders (create_refund, update_order_status).
        Gate::define('manage-orders', fn (User $user): bool => $user->is_admin);

        // Staff who may see sales figures (sales_summary).
        Gate::define('view-sales', fn (User $user): bool => $user->is_admin);
    }
}
