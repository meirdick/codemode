const { data: orders } = await tools.list_orders({ status: "delivered", limit: 20 });
const timelines = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));
const stats = {};
orders.forEach((o, i) => {
  const text = typeof timelines[i] === "string" ? timelines[i] : JSON.stringify(timelines[i]);
  const lines = text.split("\n");
  const ship = lines.find((l) => /carrier/i.test(l));
  const del = lines.find((l) => /deliver/i.test(l));
  if (!ship || !del) return;
  const carrier = (ship.match(/carrier[:= ]+"?([A-Za-z0-9 ]+?)(?:[,;")]|\s+tracking|$)/i) || [])[1];
  const t = (del.match(/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?Z?/) || [])[0];
  if (!carrier || !t) return;
  const delivered = new Date(t.includes("T") ? t : t.replace(" ", "T") + "Z");
  const days = (delivered - new Date(o.placed_at)) / 86400000;
  const c = (stats[carrier.trim()] ||= { orders: 0, total: 0 });
  c.orders++;
  c.total += days;
});
return Object.entries(stats).map(([carrier, s]) => ({
  carrier,
  orders: s.orders,
  avg_days: Math.round((s.total / s.orders) * 10) / 10,
}));
