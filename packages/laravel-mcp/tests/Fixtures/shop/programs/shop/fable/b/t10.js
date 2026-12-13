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

const byReason = {};
let approvedCount = 0;
let approvedCents = 0;
for (const r of refunds) {
  if (r.status !== 'approved') continue;
  const g = byReason[r.reason] || (byReason[r.reason] = { reason: r.reason, count: 0, cents: 0 });
  g.count += 1;
  g.cents += r.amount_cents;
  approvedCount += 1;
  approvedCents += r.amount_cents;
}

const orderIds = [];
const seen = {};
for (const r of refunds) {
  if (!seen[r.order_id]) {
    seen[r.order_id] = true;
    orderIds.push(r.order_id);
  }
}

const itemLists = await Promise.all(
  orderIds.map((id) =>
    tools.list_order_items({ order_id: id }).catch((e) => {
      console.warn(`items of order ${id}: ${e.message}`);
      return { items: [] };
    })
  )
);

// Count each product once per order.
const products = {};
for (const list of itemLists) {
  const inOrder = {};
  for (const it of list.items) {
    if (inOrder[it.product_id]) continue;
    inOrder[it.product_id] = true;
    const g = products[it.product_id] || (products[it.product_id] = { product_id: it.product_id, sku: it.sku, name: it.name, orders: 0 });
    g.orders += 1;
  }
}

const topProducts = Object.values(products)
  .sort((a, b) => b.orders - a.orders || a.product_id - b.product_id)
  .slice(0, 3);

return {
  month: '2026-11',
  approved_refunds_by_reason: Object.values(byReason)
    .sort((a, b) => b.cents - a.cents)
    .map((g) => ({ reason: g.reason, count: g.count, total_usd: g.cents / 100 })),
  approved_total: { count: approvedCount, total_usd: approvedCents / 100 },
  refund_requests: refunds.length,
  orders_with_refund_request: orderIds.length,
  top_products_in_refunded_orders: topProducts.map((p) => ({ sku: p.sku, name: p.name, orders: p.orders })),
};
