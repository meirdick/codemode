const { data: orders } = await tools.list_orders({ status: "delivered", limit: 20 });
const tsRe = /\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z| UTC)?/;
function toDate(s) {
  let t = s.replace(" UTC", "").replace(" ", "T");
  if (!/Z$/.test(t)) t += "Z";
  return new Date(t);
}
const timelines = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));
const stats = {};
const skipped = [];
orders.forEach((o, i) => {
  const text = typeof timelines[i] === "string" ? timelines[i] : JSON.stringify(timelines[i]);
  const lines = text.split("\n");
  let carrier = null;
  let delivered = null;
  for (const line of lines) {
    const m = line.match(tsRe);
    if (/ship/i.test(line) && !carrier) {
      const c = line.match(/carrier[:=\s]+"?([A-Za-z0-9][A-Za-z0-9 ]*?)"?(?:[,;)\]]|\s+tracking|\s+\(|$)/i) || line.match(/via\s+([A-Za-z0-9]+)/i);
      if (c) carrier = c[1].trim();
    }
    if (/deliver/i.test(line) && m) delivered = toDate(m[0]);
  }
  if (!carrier || !delivered) {
    skipped.push(o.number);
    return;
  }
  const days = (delivered - new Date(o.placed_at)) / 86400000;
  const s = stats[carrier] || (stats[carrier] = { carrier, orders: 0, total: 0 });
  s.orders += 1;
  s.total += days;
});
const rows = Object.values(stats).map((s) => ({
  carrier: s.carrier,
  orders: s.orders,
  avg_days: Math.round((s.total / s.orders) * 10) / 10,
}));
rows.sort((a, b) => a.avg_days - b.avg_days);
return { carriers: rows, skipped_orders: skipped };
