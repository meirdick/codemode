const orders_resp = await tools.list_orders({
  status: 'delivered',
  limit: 20
});
const orders = orders_resp.data;

const carrier_stats = {};

await Promise.all(orders.map(async (order) => {
  try {
    const timeline_text = await tools.get_order_timeline({ order_id: order.id });
    const lines = typeof timeline_text === 'string' ? timeline_text.split('\n') : [];

    let delivery_time = null;
    let carrier = 'Unknown';

    for (const line of lines) {
      const trimmed = line.trim();
      if (!trimmed) continue;

      // Check for delivery
      // Expected format: "2026-11-27T14:00:00Z delivery"
      if (trimmed.includes('delivery')) {
        const parts = trimmed.split(' ');
        if (parts.length >= 2) {
          delivery_time = new Date(parts[0]);
        }
      }

      // Check for shipment and carrier
      // Expected format: "2026-11-25T10:00:00Z shipment via FedEx (tracking: 123456789)"
      if (trimmed.includes('shipment via')) {
        const match = trimmed.match(/shipment via (.+?) \(tracking:/);
        if (match && match[1]) {
          carrier = match[1].trim();
        }
      }
    }

    if (delivery_time && !isNaN(delivery_time.getTime())) {
      const placed_at = new Date(order.placed_at);
      const diff_ms = delivery_time - placed_at;
      const diff_days = diff_ms / (1000 * 60 * 60 * 24);

      if (!carrier_stats[carrier]) {
        carrier_stats[carrier] = { total_days: 0, count: 0 };
      }
      carrier_stats[carrier].total_days += diff_days;
      carrier_stats[carrier].count += 1;
    }
  } catch (err) {
    console.error(`Error processing order ${order.id}: ${err.message}`);
  }
}));

const results = Object.entries(carrier_stats).map(([carrier, stats]) => ({
  carrier,
  average_days: parseFloat((stats.total_days / stats.count).toFixed(1)),
  order_count: stats.count
}));

return results;
