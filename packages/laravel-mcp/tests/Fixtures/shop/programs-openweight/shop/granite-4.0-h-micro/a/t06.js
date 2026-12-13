const orders = await tools.list_orders({ status: "delivered", limit: 20 });
const carriers = {};
for (const order of orders.data) {
  const placed = new Date(order.placed_at);
  const delivered = new Date(order.updated_at);
  const days = Math.round((delivered - placed) / (1000 * 60 * 60 * 24));
  carriers[order.coupon_code] = (carriers[order.coupon_code] || 0) + 1;
}
const avgDaysPerCarrier = Object.entries(carriers)
  .map(([_, count]) => {
    const totalDays = avgDaysPerCarrier.reduce((sum, [_, days]) => sum + days, 0);
    return { code: _[0], count, avgDays: totalDays / count };
  })
  .reduce((acc, { avgDays, ...rest }) => ({ ...acc, [rest.code]: rest }), {});
return avgDaysPerCarrier;
