const orders = [];
let cursor = undefined;
do {
  const page = await tools.list_orders({
    placed_from: "2026-11-01",
    placed_to: "2026-11-30",
    cursor,
    limit: 50,
  });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const valid = orders.filter((o) => o.status !== "cancelled");
const byCustomer = {};
for (const o of valid) {
  if (!byCustomer[o.customer_id]) {
    byCustomer[o.customer_id] = { customer_id: o.customer_id, orders: 0, total_cents: 0 };
  }
  byCustomer[o.customer_id].orders += 1;
  byCustomer[o.customer_id].total_cents += o.total_cents;
}

const top = Object.values(byCustomer)
  .sort((a, b) => b.total_cents - a.total_cents)
  .slice(0, 5);

const customers = await Promise.all(top.map((t) => tools.get_customer({ customer_id: t.customer_id })));

const result = top.map((t, i) => ({
  name: customers[i].name,
  email: customers[i].email,
  orders: t.orders,
  total_dollars: Math.round(t.total_cents) / 100,
}));

return result;
