const refunds = await tools.list_refunds({
  status: "approved",
  created_from: "2026-11-01",
  created_to: "2026-11-30",
});
const refundCounts = refunds.reduce((acc, r) => {
  acc[r.reason] = (acc[r.reason] || 0) + 1;
  return acc;
}, {} as Record<string, number>);
const totalRefundCents = refunds.reduce((sum, r) => sum + r.amount_cents, 0);
const totalRefundDollars = (totalRefundCents / 100).toFixed(2);

const products = await tools.search_products({
  active: true,
  created_from: "2026-11-01",
  created_to: "2026-11-30",
});
const productCounts = products.reduce((acc, p) => {
  acc[p.id] = (acc[p.id] || 0) + 1;
  return acc;
}, {} as Record<number, number>);
const mostFrequentProducts = Object.entries(productCounts)
  .sort((a, b) => b[1] - a[1])
  .slice(0, 3)
  .map(([id, _]) => tools.get_product({ product_id: Number(id) }))
  .map((p) => p.name);

return {
  refundCounts,
  totalRefundDollars,
  mostFrequentProducts,
};
