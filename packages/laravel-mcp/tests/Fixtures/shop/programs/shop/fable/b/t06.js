const page = await tools.list_orders({ status: 'delivered', limit: 20 });
const orders = page.data.slice(0, 20);

const timelines = await Promise.all(
  orders.map((o) => tools.get_order_timeline({ order_id: o.id }).catch((e) => ({ __error: e.message })))
);

function parseTs(line) {
  const m = line.match(/(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?/);
  if (m) return Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0));
  const d = line.match(/(\d{4})-(\d{2})-(\d{2})/);
  if (d) return Date.UTC(+d[1], +d[2] - 1, +d[3]);
  return null;
}

function parseCarrier(line) {
  const m =
    line.match(/carrier\s*[:=]?\s*([A-Za-z][A-Za-z0-9 .&-]*?)\s*(?:[,;()|]|tracking|$)/i) ||
    line.match(/\b(?:via|with|by)\s+([A-Za-z][A-Za-z0-9 .&-]*?)\s*(?:[,;()|]|tracking|$)/i);
  return m ? m[1].trim() : null;
}

const carriers = {};
const skipped = [];

orders.forEach((o, i) => {
  const t = timelines[i];
  if (t && t.__error) {
    skipped.push({ order: o.number, why: t.__error });
    return;
  }
  const text = typeof t === 'string' ? t : JSON.stringify(t);
  const lines = text.split(/\r?\n/).filter((l) => l.trim());
  let carrier = null;
  let deliveredAt = null;
  for (const line of lines) {
    if (/\bshipped\b|\bshipment\b|\bcarrier\b/i.test(line)) {
      const c = parseCarrier(line);
      if (c) carrier = c;
    }
    if (/\bdelivered\b/i.test(line)) {
      const ts = parseTs(line);
      if (ts !== null) deliveredAt = ts;
    }
  }
  const placedAt = Date.parse(o.placed_at);
  if (!carrier || deliveredAt === null || isNaN(placedAt)) {
    skipped.push({ order: o.number, why: !carrier ? 'no carrier in timeline' : 'no delivery time in timeline' });
    return;
  }
  const c = carriers[carrier] || (carriers[carrier] = { carrier, orders: 0, days: 0 });
  c.orders += 1;
  c.days += (deliveredAt - placedAt) / 86400000;
});

if (skipped.length) {
  console.warn(`skipped ${skipped.length} orders`);
  if (timelines.length && typeof timelines[0] === 'string') console.warn(`sample timeline:\n${timelines[0].slice(0, 600)}`);
}

const rows = Object.values(carriers)
  .map((c) => ({ carrier: c.carrier, orders: c.orders, avg_days_placed_to_delivered: Math.round((c.days / c.orders) * 10) / 10 }))
  .sort((a, b) => a.avg_days_placed_to_delivered - b.avg_days_placed_to_delivered);

return { orders_checked: orders.length, carriers: rows, skipped };
