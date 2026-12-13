const refunds = [];
let cursor;
do {
  const r = await tools.list_refunds({ created_from: "2026-11-01", created_to: "2026-11-30", limit: 50, cursor });
  refunds.push(...r.data);
  cursor = r.next_cursor;
} while (cursor);
const perReason = {};
for (const r of refunds) {
  if (r.status !== "approved") continue;
  const e = (perReason[r.reason] ||= { count: 0, total_cents: 0 });
  e.count++;
  e.total_cents += r.amount_cents;
}
const orderIds = [...new Set(refunds.map((r) => r.order_id))];
const itemLists = await Promise.all(orderIds.map((id) => tools.list_order_items({ order_id: id })));
const counts = new Map();
for (const l of itemLists) {
  for (const pid of new Set(l.items.map((i) => i.product_id))) {
    const first = l.items.find((i) => i.product_id === pid);
    const e = counts.get(pid) || { product_id: pid, sku: first.sku, name: first.name, orders: 0 };
    e.orders++;
    counts.set(pid, e);
  }
}
const top = [...counts.values()].sort((a, b) => b.orders - a.orders).slice(0, 3);
return {
  approved_by_reason: Object.entries(perReason).map(([reason, e]) => ({ reason, count: e.count, total_usd: e.total_cents / 100 })),
  top_products_in_refunded_orders: top,
};
