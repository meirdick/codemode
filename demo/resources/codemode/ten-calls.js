const ids = [1001, 1002, 1003, 1004, 1005];
const orders = await Promise.all(ids.map((id) => tools.get_order({ order_id: id })));
const lines = [];
for (const order of orders) {
  const { items } = await tools.list_order_items({ order_id: order.id });
  for (const item of items) {
    lines.push({ order: order.number, sku: item.sku, total: item.line_total_cents });
  }
}
const bySku = new Map();
for (const line of lines) {
  bySku.set(line.sku, (bySku.get(line.sku) ?? 0) + line.total);
}
const ranked = [...bySku.entries()]
  .map(([sku, cents]) => ({ sku, dollars: (cents / 100).toFixed(2) }))
  .sort((a, b) => Number(b.dollars) - Number(a.dollars));
const statuses = {};
for (const order of orders) {
  statuses[order.status] = (statuses[order.status] ?? 0) + 1;
}
const refundable = orders
  .filter((order) => order.refundable_cents > 0)
  .reduce((sum, order) => sum + order.refundable_cents, 0);
console.log(`orders: ${orders.length}, lines: ${lines.length}`);
return {
  top: ranked[0],
  skus: ranked.length,
  statuses,
  refundable_dollars: refundable / 100,
};
