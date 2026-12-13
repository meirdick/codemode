const orders = [];
let cursor = null;
do {
  const res = await tools.list_orders({
    placed_from: "2026-11-01",
    placed_to: "2026-11-30",
    limit: 50,
    cursor,
  });
  orders.push(...res.data);
  cursor = res.next_cursor;
} while (cursor);

const customerMap = new Map();
for (const order of orders) {
  if (order.status === "cancelled") continue;
  const cid = order.customer_id;
  const entry = customerMap.get(cid) || { orders: 0, total_cents: 0 };
  entry.orders += 1;
  entry.total_cents += order.total_cents;
  customerMap.set(cid, entry);
}

const topCustomers = [...customerMap.entries()]
  .map(([cid, { orders, total_cents }]) => ({ customer_id: cid, orders, total_cents }))
  .sort((a, b) => b.total_cents - a.total_cents)
  .slice(0, 5);

const result = await Promise.all(
  topCustomers.map(async ({ customer_id, orders, total_cents }) => {
    const cust = await tools.get_customer({ customer_id });
    return {
      name: cust.name,
      email: cust.email,
      number_of_orders: orders,
      total_spent_dollars: total_cents / 100,
    };
  })
);

return result;
