const orders_by_customer = {};

let cursor = null;
while (true) {
  const response = await tools.list_orders({
    placed_from: '2026-11-01',
    placed_to: '2026-11-30',
    cursor: cursor,
    limit: 50
  });

  for (const order of response.data) {
    if (order.status !== 'cancelled') {
      if (!orders_by_customer[order.customer_id]) {
        orders_by_customer[order.customer_id] = {
          order_count: 0,
          total_spend_cents: 0
        };
      }
      orders_by_customer[order.customer_id].order_count += 1;
      orders_by_customer[order.customer_id].total_spend_cents += order.total_cents;
    }
  }

  cursor = response.next_cursor;
  if (!cursor) break;
}

const customer_stats = Object.entries(orders_by_customer).map(([customer_id, stats]) => ({
  customer_id: parseInt(customer_id),
  order_count: stats.order_count,
  total_spend_cents: stats.total_spend_cents
}));

// Sort by order count descending, then total spend descending
customer_stats.sort((a, b) => b.order_count - a.order_count || b.total_spend_cents - a.total_spend_cents);

const top_five_ids = customer_stats.slice(0, 5);

const top_customers = await Promise.all(top_five_ids.map(async (stat) => {
  const customer = await tools.get_customer({ customer_id: stat.customer_id });
  return {
    name: customer.name,
    email: customer.email,
    order_count: stat.order_count,
    total_spend_dollars: stat.total_spend_cents / 100
  };
}));

return top_customers;
