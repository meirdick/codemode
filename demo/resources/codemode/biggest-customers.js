// Who were our five biggest customers in November 2026? (corpus task t01)
const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: "2026-11-01", placed_to: "2026-11-30", limit: 50, cursor });
  orders.push(...page.data.filter((o) => o.status !== "cancelled"));
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const byCustomer = new Map();
for (const o of orders) {
  const c = byCustomer.get(o.customer_id) ?? { orders: 0, cents: 0 };
  c.orders += 1;
  c.cents += o.total_cents;
  byCustomer.set(o.customer_id, c);
}

const top = [...byCustomer.entries()].sort((a, b) => b[1].cents - a[1].cents).slice(0, 5);
const customers = await Promise.all(top.map(([id]) => tools.get_customer({ customer_id: id })));

return top.map(([id, c], i) => ({
  name: customers[i].name,
  email: customers[i].email,
  orders: c.orders,
  total_spend: c.cents / 100,
}));
