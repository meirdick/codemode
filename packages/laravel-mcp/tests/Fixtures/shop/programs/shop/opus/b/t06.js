const page = await tools.list_orders({ status: "delivered", limit: 20 });
const orders = page.data;
const timelines = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));
const isoRe = /\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?Z?/;
const toDate = (s) => new Date(s.replace(" ", "T").replace(/Z?$/, "Z"));
const stats = {};
const skipped = [];
orders.forEach((o, i) => {
  const text = typeof timelines[i] === "string" ? timelines[i] : JSON.stringify(timelines[i]);
  const lines = text.split("\n");
  let carrier = null;
  let deliveredAt = null;
  for (const line of lines) {
    const ts = line.match(isoRe);
    if (/ship/i.test(line) && !carrier) {
      const m = line.match(/(?:carrier[:=]?\s*|via\s+|with\s+)([A-Za-z][A-Za-z0-9 &.-]*?)(?=\s*(?:[,;()]|tracking|$))/i);
      if (m) carrier = m[1].trim();
    }
    if (/deliver/i.test(line) && ts) deliveredAt = toDate(ts[0]);
  }
  if (!carrier || !deliveredAt) {
    skipped.push(o.number);
    return;
  }
  const days = (deliveredAt - new Date(o.placed_at)) / 86400000;
  const s = stats[carrier] || (stats[carrier] = { orders: 0, totalDays: 0 });
  s.orders += 1;
  s.totalDays += days;
});
if (skipped.length) console.log(`could not parse: ${skipped.join(", ")}`);
return Object.keys(stats)
  .map((c) => ({ carrier: c, orders: stats[c].orders, avg_days: Math.round((stats[c].totalDays / stats[c].orders) * 10) / 10 }))
  .sort((a, b) => a.avg_days - b.avg_days);
