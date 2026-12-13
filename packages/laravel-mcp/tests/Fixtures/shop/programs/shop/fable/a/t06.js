const { data: orders } = await tools.list_orders({ status: 'delivered', limit: 20 });
const timelines = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));

const tsRe = /(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}(?::\d{2})?)/;
const parseTime = (line) => {
  const m = line.match(tsRe);
  if (!m) return null;
  const time = m[2].length === 5 ? `${m[2]}:00` : m[2];
  return new Date(`${m[1]}T${time}Z`);
};
const carrierRe = /\b(?:via|carrier\s*[:=]?|with|by)\s*([A-Za-z][A-Za-z0-9 .&-]*?)(?=\s*(?:[,;()]|\btracking\b|$))/i;

const byCarrier = new Map();
const unparsed = [];

orders.forEach((order, i) => {
  const text = typeof timelines[i] === 'string' ? timelines[i] : JSON.stringify(timelines[i]);
  const lines = text.split('\n').map((l) => l.trim()).filter(Boolean);
  const shippedLine = lines.find((l) => /\bshipped\b|\bshipment\b/i.test(l));
  const deliveredLine = [...lines].reverse().find((l) => /\bdelivered\b/i.test(l));
  const carrier = shippedLine?.match(carrierRe)?.[1]?.trim();
  const deliveredAt = deliveredLine ? parseTime(deliveredLine) : null;

  if (!carrier || !deliveredAt || Number.isNaN(deliveredAt.getTime())) {
    unparsed.push({ order: order.number, shipped_line: shippedLine ?? null, delivered_line: deliveredLine ?? null });
    return;
  }
  const days = (deliveredAt.getTime() - new Date(order.placed_at).getTime()) / 86400000;
  const entry = byCarrier.get(carrier) ?? { carrier, orders: 0, days: 0 };
  entry.orders += 1;
  entry.days += days;
  byCarrier.set(carrier, entry);
});

const carriers = [...byCarrier.values()]
  .map((c) => ({ carrier: c.carrier, orders: c.orders, avg_days_to_delivery: Math.round((c.days / c.orders) * 10) / 10 }))
  .sort((a, b) => a.avg_days_to_delivery - b.avg_days_to_delivery);

const result = { orders_checked: orders.length, carriers };
if (unparsed.length) result.unparsed = unparsed;
return result;
