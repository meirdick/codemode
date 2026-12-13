const refunds = [];
let cursor;
do {
  const page = await tools.list_refunds({ created_from: "2026-11-01", created_to: "2026-11-30", cursor, limit: 50 });
  refunds.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const byReason = {};
for (const r of refunds) {
  if (r.status !== "approved") continue;
  const x = byReason[r.reason] || (byReason[r.reason] = { reason: r.reason, count: 0, cents: 0 });
  x.count += 1;
  x.cents += r.amount_cents;
}
const approved = Object.values(byReason).map((x) => ({ reason: x.reason, count: x.count, total_usd: x.cents / 100 }));

const orderIds = Array.from(new Set(refunds.map((r) => r.order_id)));
const itemLists = await Promise.all(orderIds.map((id) => tools.list_order_items({ order_id: id })));
const prods = {};
for (const l of itemLists) {
  const seen = new Set();
  for (const it of l.items) {
    if (seen.has(it.product_id)) continue;
    seen.add(it.product_id);
    const p = prods[it.product_id] || (prods[it.product_id] = { product_id: it.product_id, sku: it.sku, name: it.name, orders: 0 });
    p.orders += 1;
  }
}
const topProducts = Object.values(prods).sort((a, b) => b.orders - a.orders).slice(0, 3);
return { approved_refunds_by_reason: approved, top_products_in_refunded_orders: topProducts };
