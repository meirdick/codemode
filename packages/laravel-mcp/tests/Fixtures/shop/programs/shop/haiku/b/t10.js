const refunds = [];
let cursor = undefined;
do {
  const page = await tools.list_refunds({ created_from: "2026-11-01", created_to: "2026-11-30", cursor, limit: 50 });
  refunds.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const approved = refunds.filter((r) => r.status === "approved");
const byReason = {};
for (const r of approved) {
  if (!byReason[r.reason]) byReason[r.reason] = { reason: r.reason, count: 0, total_cents: 0 };
  byReason[r.reason].count += 1;
  byReason[r.reason].total_cents += r.amount_cents;
}
const reasonRows = Object.values(byReason).map((x) => ({
  reason: x.reason,
  count: x.count,
  total_dollars: x.total_cents / 100,
}));

const orderIds = [...new Set(refunds.map((r) => r.order_id))];
const itemLists = await Promise.all(orderIds.map((id) => tools.list_order_items({ order_id: id })));

const counts = {};
for (const list of itemLists) {
  const seen = new Set();
  for (const item of list.items) {
    if (seen.has(item.product_id)) continue;
    seen.add(item.product_id);
    if (!counts[item.product_id]) counts[item.product_id] = { product_id: item.product_id, name: item.name, orders: 0 };
    counts[item.product_id].orders += 1;
  }
}

const topProducts = Object.values(counts)
  .sort((a, b) => b.orders - a.orders)
  .slice(0, 3);

return { approved_by_reason: reasonRows, top_products_in_refund_orders: topProducts };
