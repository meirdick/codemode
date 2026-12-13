const refunds = await tools.list_refunds({
  status: "approved",
  created_from: "2026-11-01",
  created_to: "2026-11-30",
});
const refundCounts = refunds.reduce((acc, r) => {
  acc[r.reason] = (acc[r.reason] || 0) + 1;
  return acc;
}, {} as Record<string, number>);
const totalRefunded = refunds.reduce((sum, r) => sum + r.amount_cents / 100, 0);
const productCounts = await tools.list_order_items({
  order_id: 0,
});
const ordersWithRefund = refunds.map((r) => {
  const items = (await tools.list_order_items({ order_id: r.order_id })).data.items;
  return items.map((i) => i.sku);
}).flat();
const mostFrequentProducts = productCounts
  .map((item) => ({ sku: item.sku, count: item.items.length }))
  .sort((a, b) => b.count - a.count)
  .slice(0, 3);
{
  return {
    refund_counts: refundCounts,
    total_refunded: totalRefunded,
    top_products: mostFrequentProducts,
  };
}
