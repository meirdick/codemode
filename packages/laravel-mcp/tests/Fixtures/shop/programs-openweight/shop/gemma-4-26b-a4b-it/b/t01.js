const orders_in_month = [];
let cursor = null;

// Step 1: Fetch all orders from November 2026
while (true) {
  const result = await tools.list_orders({
    placed_from: '2026-11-01',
    placed_to: '2026-11-30',
    limit: 50,
    cursor: cursor
  });
  
  orders_in_month.push(...result.data);
  cursor = result.next_cursor;
  if (!cursor) break;
}

// Step 2: Group and aggregate by customer, excluding 'cancelled' orders
const customer_aggregation = {};
for (const order of orders_in_month) {
  if (order.status !== 'cancelled') {
    if (!customer_aggregation[order.customer_id]) {
      customer_aggregation[order.customer_id] = {
        orderCount: 0,
        totalSpendCents: 0
      };
    }
    customer_aggregation[order.customer_id].orderCount += 1;
    customer_aggregation[order.customer_id].totalSpendCents += order.total_cents;
  }
}

// Step 3: Convert to array and sort by total spend (descending)
const sorted_customers = Object.entries(customer_aggregation)
  .map(([customer_id, stats]) => ({
    customer_id: parseInt(customer_id, 10),
    orderCount: stats.orderCount,
    totalSpendCents: stats.totalSpendCents
  }))
  .sort((a, b) => b.totalSpendCents - a.totalSpendCents)
  .slice(0, 5);

// Step 4: Fetch customer details for the top 5
const top_customers = await Promise.all(
  sorted_customers.map(async (c) => {
    const customer = await tools.get_customer({ customer_id: c.customer_id });
    return {
      name: customer.name,
      email: customer.email,
      order_count: c.orderCount,
      total_spend_dollars: c.totalSpendCents / 100
    };
  })
);

return top_customers;
