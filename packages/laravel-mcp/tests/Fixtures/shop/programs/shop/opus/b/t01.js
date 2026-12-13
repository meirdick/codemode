const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: "2026-11-01", placed_to: "2026-11-30", limit: 50, cursor });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const byCustomer = {};
for (const o of orders) {
  if (o.status === "cancelled") continue;
  const c = byCustomer[o.customer_id] || (byCustomer[o.customer_id] = { customer_id: o.customer_id, orders: 0, spend_cents: 0 });
  c.orders += 1;
  c.spend_cents += o.total_cents;
}
const top = Object.values(byCustomer)
  .sort((a, b) => b.spend_cents - a.spend_cents || a.customer_id - b.customer_id)
  .slice(0, 5);
const customers = await Promise.all(top.map((t) => tools.get_customer({ customer_id: t.customer_id })));
return top.map((t, i) => ({
  name: customers[i].name,
  email: customers[i].email,
  orders: t.orders,
  total_spend_usd: Math.round(t.spend_cents) / 100,
}));
