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

const byCustomer = {};
for (const o of orders) {
  if (o.status === 'cancelled') continue;
  const c = byCustomer[o.customer_id] || (byCustomer[o.customer_id] = { customer_id: o.customer_id, orders: 0, cents: 0 });
  c.orders += 1;
  c.cents += o.total_cents;
}

const top = Object.values(byCustomer)
  .sort((a, b) => b.cents - a.cents || b.orders - a.orders || a.customer_id - b.customer_id)
  .slice(0, 5);

const customers = await Promise.all(
  top.map((t) => tools.get_customer({ customer_id: t.customer_id }).catch(() => null))
);

return top.map((t, i) => ({
  rank: i + 1,
  customer_id: t.customer_id,
  name: customers[i] ? customers[i].name : null,
  email: customers[i] ? customers[i].email : null,
  orders: t.orders,
  total_spend_usd: t.cents / 100,
}));
