const orders = [];
let cursor;
do {
  const r = await tools.list_orders({ placed_from: "2026-11-01", placed_to: "2026-11-30", limit: 50, cursor });
  orders.push(...r.data);
  cursor = r.next_cursor;
} while (cursor);
const by = new Map();
for (const o of orders) {
  if (o.status === "cancelled") continue;
  const e = by.get(o.customer_id) || { customer_id: o.customer_id, orders: 0, cents: 0 };
  e.orders++;
  e.cents += o.total_cents;
  by.set(o.customer_id, e);
}
const top = [...by.values()].sort((a, b) => b.cents - a.cents).slice(0, 5);
const custs = await Promise.all(top.map((t) => tools.get_customer({ customer_id: t.customer_id })));
return top.map((t, i) => ({
  name: custs[i].name,
  email: custs[i].email,
  orders: t.orders,
  total_spend_usd: Math.round(t.cents) / 100,
}));
