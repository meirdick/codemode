// November 2026 refunds: approved count and total per reason; top 3 products in orders with a refund request.
const refunds = [];
let cursor;
do {
  const page = await tools.list_refunds({ created_from: '2026-11-01', created_to: '2026-11-30', limit: 50, cursor });
  refunds.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const byReason = {};
for (const r of refunds) {
  if (r.status !== 'approved') continue;
  byReason[r.reason] ??= { count: 0, total: 0 };
  byReason[r.reason].count += 1;
  byReason[r.reason].total += r.amount_cents;
}
for (const k of Object.keys(byReason)) byReason[k].total = byReason[k].total / 100;

const orderIds = [...new Set(refunds.map((r) => r.order_id))];
const itemLists = await Promise.all(orderIds.map((id) => tools.list_order_items({ order_id: id })));
const counts = new Map();
for (const { items } of itemLists) {
  for (const sku of new Set(items.map((i) => i.sku))) {
    const name = items.find((i) => i.sku === sku).name;
    const c = counts.get(sku) ?? { sku, name, orders: 0 };
    c.orders += 1;
    counts.set(sku, c);
  }
}
const topProducts = [...counts.values()].sort((a, b) => b.orders - a.orders || a.name.localeCompare(b.name)).slice(0, 3);

return { approved_by_reason: byReason, refund_requests: refunds.length, top_products: topProducts };
