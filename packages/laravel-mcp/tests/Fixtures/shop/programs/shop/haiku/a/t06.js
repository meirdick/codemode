const page = await tools.list_orders({ status: "delivered", limit: 20 });
const orders = page.data;

const timelines = await Promise.all(
  orders.map((o) => tools.get_order_timeline({ order_id: o.id })),
);

const byCarrier = {};
orders.forEach((o, i) => {
  const text = String(timelines[i]);
  const shipped = text.match(/shipment.*carrier[:=]\s*([A-Za-z0-9 _-]+?)[,;)]/i);
  const delivered = text.match(/delivery[^\n]*?(\d{4}-\d{2}-\d{2}T[\d:]+Z)/i);
  if (!shipped || !delivered) return;
  const carrier = shipped[1].trim();
  const days =
    (Date.parse(delivered[1]) - Date.parse(o.placed_at)) / 86400000;
  byCarrier[carrier] ??= { total: 0, count: 0 };
  byCarrier[carrier].total += days;
  byCarrier[carrier].count += 1;
});

const result = Object.entries(byCarrier).map(([carrier, v]) => ({
  carrier,
  average_days: Math.round((v.total / v.count) * 10) / 10,
  orders: v.count,
}));

return result;
