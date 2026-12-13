const ordersResponse = await tools.list_orders({ status: 'delivered', limit: 20 });
const orders = ordersResponse.data;

const carrierStats = {};

await Promise.all(orders.map(async (order) => {
  try {
    const timeline = await tools.get_order_timeline({ order_id: order.id });
    const lines = typeof timeline === 'string' ? timeline.split('\n') : [];
    
    let carrier = null;
    let deliveryDate = null;

    for (const line of lines) {
      if (line.includes('Shipped via')) {
        // Example: "Shipped via FedEx on 2026-11-21 10:00:00 UTC with tracking number ..."
        const match = line.match(/Shipped via (.*?) on/);
        if (match) {
          carrier = match[1].trim();
        }
      } else if (line.includes('Delivered on')) {
        // Example: "Delivered on 2026-11-23 14:00:00 UTC"
        const match = line.match(/Delivered on (.*?) UTC/);
        if (match) {
          deliveryDate = new Date(match[1] + ' UTC');
        }
      }
    }

    if (carrier && deliveryDate) {
      const placedDate = new Date(order.placed_at);
      const diffDays = (deliveryDate - placedDate) / (1000 * 60 * 60 * 24);
      
      if (!carrierStats[carrier]) {
        carrierStats[carrier] = { totalDays: 0, count: 0 };
      }
      carrierStats[carrier].totalDays += diffDays;
      carrierStats[carrier].count += 1;
    }
  } catch (e) {
    console.warn(`Failed to get timeline for order ${order.id}: ${e.message}`);
  }
}));

const result = Object.entries(carrierStats).map(([carrier, stats]) => ({
  carrier,
  average_days: parseFloat((stats.totalDays / stats.count).toFixed(1)),
  order_count: stats.count
}));

return result;
