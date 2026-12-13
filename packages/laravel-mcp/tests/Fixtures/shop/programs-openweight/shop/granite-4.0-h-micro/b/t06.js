const recent_delivered_orders = await tools.list_orders({
  status: "delivered",
  limit: 20,
});
const carriers = {};
for (const order of recent_delivered_orders.data) {
  const placed = new Date(order.placed_at);
  const delivered = new Date(order.updated_at);
  const days = Math.round((delivered - placed) / (1000 * 60 * 60 * 24));
  carriers[order.coupon_code ?? ""] = (carriers[order.coupon_code ?? ""] ?? 0) + 1;
}
const carrierStats = Object.entries(carriers)
  .map(
    ([carrier, count]) =>
      ({
        carrier,
        orders: count,
        avgDays: count > 0 ? (Object.values(carriers).reduce((sum, c) => sum + c, 0) / Object.keys(carriers).length).toFixed(1) : "N/A",
      })
  )
  .sort((a, b) => a.carrier.localeCompare(b.carrier));
return { carrierStats };
