const orders = [];
let cursor;
do {
  const page = await tools.list_orders({
    placed_from: '2026-11-01',
    placed_to: '2026-11-30',
    limit: 50,
    ...(cursor ? { cursor } : {}),
  });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const byCustomer = new Map();
for (const order of orders) {
  if (order.status === 'cancelled') continue;
  const entry = byCustomer.get(order.customer_id) ?? { customer_id: order.customer_id, orders: 0, cents: 0 };
  entry.orders += 1;
  entry.cents += order.total_cents;
  byCustomer.set(order.customer_id, entry);
}

const top = [...byCustomer.values()].sort((a, b) => b.cents - a.cents || a.customer_id - b.customer_id).slice(0, 5);
const customers = await Promise.all(top.map((t) => tools.get_customer({ customer_id: t.customer_id })));

return top.map((t, i) => ({
  name: customers[i].name,
  email: customers[i].email,
  orders: t.orders,
  total_spend_usd: t.cents / 100,
}));
