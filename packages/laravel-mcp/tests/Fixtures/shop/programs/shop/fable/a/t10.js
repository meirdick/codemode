const refunds = [];
let cursor;
do {
  const page = await tools.list_refunds({
    created_from: '2026-11-01',
    created_to: '2026-11-30',
    limit: 50,
    ...(cursor ? { cursor } : {}),
  });
  refunds.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const byReason = new Map();
for (const refund of refunds) {
  if (refund.status !== 'approved') continue;
  const entry = byReason.get(refund.reason) ?? { reason: refund.reason, count: 0, cents: 0 };
  entry.count += 1;
  entry.cents += refund.amount_cents;
  byReason.set(refund.reason, entry);
}
const approved = [...byReason.values()]
  .sort((a, b) => b.cents - a.cents)
  .map((r) => ({ reason: r.reason, refunds: r.count, total_usd: r.cents / 100 }));

const orderIds = [...new Set(refunds.map((r) => r.order_id))];
const itemLists = await Promise.all(orderIds.map((order_id) => tools.list_order_items({ order_id })));

const products = new Map();
for (const list of itemLists) {
  const seen = new Set();
  for (const item of list.items) {
    if (seen.has(item.product_id)) continue;
    seen.add(item.product_id);
    const entry = products.get(item.product_id) ?? { product_id: item.product_id, sku: item.sku, name: item.name, orders: 0 };
    entry.orders += 1;
    products.set(item.product_id, entry);
  }
}
const topProducts = [...products.values()]
  .sort((a, b) => b.orders - a.orders || a.product_id - b.product_id)
  .slice(0, 3)
  .map((p) => ({ sku: p.sku, name: p.name, orders_with_refund_request: p.orders }));

return {
  month: '2026-11',
  approved_refunds_by_reason: approved,
  approved_total: {
    refunds: approved.reduce((n, r) => n + r.refunds, 0),
    total_usd: [...byReason.values()].reduce((n, r) => n + r.cents, 0) / 100,
  },
  orders_with_refund_requests: orderIds.length,
  top_products: topProducts,
};
