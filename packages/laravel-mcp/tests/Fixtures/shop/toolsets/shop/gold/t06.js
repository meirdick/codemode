// Average days from placement to delivery per carrier, 20 most recent delivered orders.
const { data: orders } = await tools.list_orders({ status: 'delivered', limit: 20 });
const timelines = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));

const toTime = (line) => Date.parse(line.slice(0, 16).replace(' ', 'T') + ':00Z');
const perCarrier = {};
timelines.forEach((text, i) => {
  const lines = text.split('\n');
  const placed = lines.find((l) => /^\S+ \S+\s+placed\b/.test(l));
  const shipped = lines.find((l) => /^\S+ \S+\s+shipped\b/.test(l));
  const delivered = lines.find((l) => /^\S+ \S+\s+delivered\b/.test(l));
  if (!placed || !shipped || !delivered) {
    console.log(`order ${orders[i].id}: timeline incomplete`);
    return;
  }
  const carrier = /carrier (\w+)/.exec(shipped)[1];
  const days = (toTime(delivered) - toTime(placed)) / 86400000;
  perCarrier[carrier] ??= { orders: 0, days: 0 };
  perCarrier[carrier].orders += 1;
  perCarrier[carrier].days += days;
});

return Object.entries(perCarrier)
  .map(([carrier, s]) => ({ carrier, orders: s.orders, avg_days: Math.round((s.days / s.orders) * 10) / 10 }))
  .sort((a, b) => a.avg_days - b.avg_days);
