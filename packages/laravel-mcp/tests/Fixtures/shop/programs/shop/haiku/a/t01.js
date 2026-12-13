const orders = [];
let cursor = undefined;
do {
  const page = await tools.list_orders({
    placed_from: "2026-11-01",
    placed_to: "2026-11-30",
    limit: 50,
    cursor,
  });
  orders.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const byCustomer = new Map();
for (const o of orders) {
  if (o.status === "cancelled") continue;
  const agg = byCustomer.get(o.customer_id) ?? { orders: 0, totalCents: 0 };
  agg.orders += 1;
  agg.totalCents += o.total_cents;
  byCustomer.set(o.customer_id, agg);
}

const top = [...byCustomer.entries()]
  .sort((a, b) => b[1].totalCents - a[1].totalCents)
  .slice(0, 5);

const customers = await Promise.all(
  top.map(([id]) => tools.get_customer({ customer_id: id })),
);

const result = top.map(([id, agg], i) => ({
  name: customers[i].name,
  email: customers[i].email,
  orders: agg.orders,
  total_spend_dollars: Math.round(agg.totalCents) / 100,
}));

return result;
