const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: "2026-11-01", placed_to: "2026-11-30", limit: 50, cursor });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const byCustomer = new Map();
for (const o of orders) {
  if (o.status === "cancelled") continue;
  const s = byCustomer.get(o.customer_id) ?? { orders: 0, cents: 0 };
  s.orders += 1;
  s.cents += o.total_cents;
  byCustomer.set(o.customer_id, s);
}

const top = [...byCustomer.entries()].sort((a, b) => b[1].cents - a[1].cents).slice(0, 5);
const customers = await Promise.all(top.map(([id]) => tools.get_customer({ customer_id: id })));
console.log(`${orders.length} orders in November, ${byCustomer.size} customers`);
return top.map(([id, s], i) => ({
  customer_id: id,
  name: customers[i].name,
  email: customers[i].email,
  orders: s.orders,
  total_spend_usd: Math.round(s.cents) / 100,
}));
