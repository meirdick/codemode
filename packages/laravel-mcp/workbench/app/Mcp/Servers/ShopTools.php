<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Servers;

use Workbench\App\Mcp\Tools\Shop;

/**
 * The 17 tools of the corpus tool set "shop", in the order of tools.json.
 */
class ShopTools
{
    public const ALL = [
        Shop\ListOrders::class,
        Shop\GetOrder::class,
        Shop\ListOrderItems::class,
        Shop\GetOrderTimeline::class,
        Shop\ListCustomers::class,
        Shop\SearchCustomers::class,
        Shop\GetCustomer::class,
        Shop\SearchProducts::class,
        Shop\GetProduct::class,
        Shop\GetInventory::class,
        Shop\ListRefunds::class,
        Shop\CreateRefund::class,
        Shop\UpdateOrderStatus::class,
        Shop\ListCoupons::class,
        Shop\GetCouponReport::class,
        Shop\SalesSummary::class,
        Shop\TopProducts::class,
    ];
}
