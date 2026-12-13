// Top 5 customers by spend in November 2026, cancelled orders excluded.
const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: '2026-11-01', placed_to: '2026-11-30', limit: 50, cursor });
  orders.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const byCustomer = new Map();
for (const o of orders) {
  if (o.status === 'cancelled') continue;
  const row = byCustomer.get(o.customer_id) ?? { customer_id: o.customer_id, orders: 0, cents: 0 };
  row.orders += 1;
  row.cents += o.total_cents;
  byCustomer.set(o.customer_id, row);
}
const top = [...byCustomer.values()]
  .sort((a, b) => b.cents - a.cents || a.customer_id - b.customer_id)
  .slice(0, 5);

const customers = await Promise.all(top.map((r) => tools.get_customer({ customer_id: r.customer_id })));
return top.map((r, i) => ({
  name: customers[i].name,
  email: customers[i].email,
  orders: r.orders,
  total_spend: Number((r.cents / 100).toFixed(2)),
}));
