const refunds = [];
let cursor = undefined;
do {
  const page = await tools.list_refunds({
    created_from: "2026-11-01",
    created_to: "2026-11-30",
    limit: 50,
    cursor,
  });
  refunds.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const approved = refunds.filter((r) => r.status === "approved");
const perReason = {};
for (const r of approved) {
  perReason[r.reason] ??= { count: 0, dollars: 0 };
  perReason[r.reason].count += 1;
  perReason[r.reason].dollars += r.amount_cents / 100;
}

const requestOrderIds = [...new Set(refunds.map((r) => r.order_id))];
const itemLists = await Promise.all(
  requestOrderIds.map((id) => tools.list_order_items({ order_id: id })),
);

const productOrderCount = {};
for (const list of itemLists) {
  const seen = new Set(list.items.map((i) => i.sku));
  for (const sku of seen) {
    productOrderCount[sku] = (productOrderCount[sku] ?? 0) + 1;
  }
}

const topProducts = Object.entries(productOrderCount)
  .sort((a, b) => b[1] - a[1])
  .slice(0, 3)
  .map(([sku, orders]) => ({ sku, orders }));

return {
  approved_refunds_by_reason: perReason,
  top_products_in_refund_orders: topProducts,
};
