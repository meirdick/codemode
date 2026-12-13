const matches = [];
let p = 1;
let last = 1;
do {
  const res = await tools.search_customers({ query: 'Priya', page: p, per_page: 50 });
  matches.push(...res.data);
  last = res.meta.last_page;
  p += 1;
} while (p <= last);

if (matches.length === 0) return { found: false, message: 'No customer called Priya was found.' };
if (matches.length > 1) console.log(`${matches.length} customers match "Priya"`);

function parseTs(line) {
  const m = line.match(/(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?/);
  if (m) return Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0));
  const d = line.match(/(\d{4})-(\d{2})-(\d{2})/);
  if (d) return Date.UTC(+d[1], +d[2] - 1, +d[3]);
  return null;
}

const now = Date.now();

const results = await Promise.all(
  matches.slice(0, 20).map(async (c) => {
    const base = { customer_id: c.id, name: c.name, email: c.email };
    const page = await tools.list_orders({ customer_id: c.id, limit: 1 });
    const order = page.data[0];
    if (!order) return { ...base, message: 'This customer has no orders.' };

    const out = { ...base, order_number: order.number, status: order.status, placed_at: order.placed_at };
    if (order.status !== 'shipped') return { ...out, chase: false };

    const t = await tools.get_order_timeline({ order_id: order.id });
    const text = typeof t === 'string' ? t : JSON.stringify(t);
    let shippedAt = null;
    let carrier = null;
    let tracking = null;
    for (const line of text.split(/\r?\n/)) {
      if (!/\bshipped\b|\bshipment\b/i.test(line)) continue;
      const ts = parseTs(line);
      if (ts === null) continue;
      shippedAt = ts;
      const cm =
        line.match(/carrier\s*[:=]?\s*([A-Za-z][A-Za-z0-9 .&-]*?)\s*(?:[,;()|]|tracking|$)/i) ||
        line.match(/\b(?:via|with|by)\s+([A-Za-z][A-Za-z0-9 .&-]*?)\s*(?:[,;()|]|tracking|$)/i);
      if (cm) carrier = cm[1].trim();
      const tm = line.match(/tracking(?:\s+(?:number|no\.?|code|id))?\s*[:#=]?\s*#?\s*([A-Za-z0-9][A-Za-z0-9-]{3,})/i);
      if (tm) tracking = tm[1];
    }
    if (shippedAt === null) {
      console.warn(`could not read ship date of ${order.number}:\n${text.slice(0, 500)}`);
      return { ...out, chase: null, message: 'Shipped, but the ship date could not be read from the timeline.', timeline: text.slice(0, 1000) };
    }
    const days = (now - shippedAt) / 86400000;
    if (days > 7) {
      return {
        ...out,
        chase: true,
        ship_date: new Date(shippedAt).toISOString(),
        days_since_shipped: Math.round(days * 10) / 10,
        carrier,
        tracking_number: tracking,
      };
    }
    return { ...out, chase: false, days_since_shipped: Math.round(days * 10) / 10 };
  })
);

return { found: true, matches: matches.length, customers: results };
