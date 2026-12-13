const refunds = [];
let cursor;
do {
  const r = await tools.list_refunds({ created_from: "2026-11-01", created_to: "2026-11-30", limit: 50, cursor });
  refunds.push(...r.data);
  cursor = r.next_cursor;
} while (cursor);

const byReason = {};
for (const r of refunds) {
  if (r.status !== "approved") continue;
  const s = (byReason[r.reason] ??= { count: 0, total_usd: 0 });
  s.count++;
  s.total_usd += r.amount_cents;
}
for (const s of Object.values(byReason)) s.total_usd = s.total_usd / 100;

const orderIds = [...new Set(refunds.map((r) => r.order_id))];
const items = await Promise.all(orderIds.map((order_id) => tools.list_order_items({ order_id })));
const counts = new Map();
for (const { items: lines } of items) {
  const seen = new Set();
  for (const l of lines) {
    if (seen.has(l.product_id)) continue;
    seen.add(l.product_id);
    const c = counts.get(l.product_id) ?? { product_id: l.product_id, sku: l.sku, name: l.name, orders: 0 };
    c.orders++;
    counts.set(l.product_id, c);
  }
}
const topProducts = [...counts.values()].sort((a, b) => b.orders - a.orders).slice(0, 3);
return { approved_by_reason: byReason, refund_requests: refunds.length, orders_with_refund_requests: orderIds.length, top_products: topProducts };
