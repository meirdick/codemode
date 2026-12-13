const { data: orders } = await tools.list_orders({ status: "delivered", limit: 20 });
const timelines = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));

const tsRe = /\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?Z?/;
const toDate = (s) => new Date(s.replace(" ", "T").replace(/(:\d{2})$/, "$1").replace(/([^Z])$/, "$1Z"));

const byCarrier = new Map();
const skipped = [];
orders.forEach((o, i) => {
  const text = typeof timelines[i] === "string" ? timelines[i] : JSON.stringify(timelines[i]);
  const lines = text.split("\n");
  const shipLine = lines.find((l) => /ship/i.test(l));
  const delLine = lines.find((l) => /deliver/i.test(l));
  const delTs = delLine?.match(tsRe)?.[0];
  let carrier = null;
  if (shipLine) {
    const m = shipLine.match(/(?:via|carrier[:=]?|with|by)\s+([A-Za-z][A-Za-z0-9 &.-]*?)(?=\s*(?:[,;(]|tracking|$))/i);
    carrier = m ? m[1].trim() : null;
  }
  if (!delTs || !carrier) { skipped.push({ order: o.number, line: shipLine ?? null }); return; }
  const days = (toDate(delTs) - new Date(o.placed_at)) / 86400000;
  const s = byCarrier.get(carrier) ?? { orders: 0, days: 0 };
  s.orders += 1;
  s.days += days;
  byCarrier.set(carrier, s);
});
if (skipped.length) console.log("could not parse:", JSON.stringify(skipped));
return [...byCarrier.entries()]
  .map(([carrier, s]) => ({ carrier, orders: s.orders, avg_days: Math.round((s.days / s.orders) * 10) / 10 }))
  .sort((a, b) => a.avg_days - b.avg_days);
