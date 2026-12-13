const refunds = [];
let cursor;
do {
  const page = await tools.list_refunds({ created_from: "2026-11-01", created_to: "2026-11-30", limit: 50, cursor });
  refunds.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const byReason = {};
for (const r of refunds) {
  if (r.status !== "approved") continue;
  const b = byReason[r.reason] || (byReason[r.reason] = { reason: r.reason, count: 0, total_cents: 0 });
  b.count++;
  b.total_cents += r.amount_cents;
}

const orderIds = [...new Set(refunds.map((r) => r.order_id))];
const itemLists = await Promise.all(orderIds.map((id) => tools.list_order_items({ order_id: id })));
const prod = {};
for (const l of itemLists) {
  const seen = new Set();
  for (const it of l.items) {
    if (seen.has(it.product_id)) continue;
    seen.add(it.product_id);
    const p = prod[it.product_id] || (prod[it.product_id] = { product_id: it.product_id, sku: it.sku, name: it.name, orders: 0 });
    p.orders++;
  }
}
return {
  approved_by_reason: Object.values(byReason)
    .sort((a, b) => b.total_cents - a.total_cents)
    .map((b) => ({ reason: b.reason, count: b.count, total_usd: b.total_cents / 100 })),
  orders_with_refund_requests: orderIds.length,
  top_products: Object.values(prod).sort((a, b) => b.orders - a.orders || a.product_id - b.product_id).slice(0, 3),
};
