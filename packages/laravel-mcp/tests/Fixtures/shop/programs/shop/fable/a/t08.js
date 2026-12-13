const matches = [];
let page = 1;
while (true) {
  const res = await tools.search_customers({ query: 'Priya', page, per_page: 50 });
  matches.push(...res.data);
  if (page >= res.meta.last_page) break;
  page += 1;
}
if (matches.length === 0) return { found: false, message: 'No customer with "Priya" in the name or email.' };

const tsRe = /(\d{4}-\d{2}-\d{2})(?:[T ](\d{2}:\d{2}(?::\d{2})?))?/;
const carrierRe = /\b(?:via|carrier\s*[:=]?|with|by)\s*([A-Za-z][A-Za-z0-9 .&-]*?)(?=\s*(?:[,;()]|\btracking\b|$))/i;
const trackingRe = /tracking(?:\s*(?:number|no\.?|#))?\s*[:=#]?\s*([A-Z0-9][A-Z0-9-]{5,})/i;

const check = async (customer) => {
  const base = { customer: { id: customer.id, name: customer.name, email: customer.email } };
  const { data } = await tools.list_orders({ customer_id: customer.id, limit: 1 });
  const order = data[0];
  if (!order) return { ...base, message: 'This customer has no orders.' };
  if (order.status !== 'shipped') return { ...base, order_number: order.number, status: order.status };

  const timeline = await tools.get_order_timeline({ order_id: order.id });
  const text = typeof timeline === 'string' ? timeline : JSON.stringify(timeline);
  const lines = text.split('\n').map((l) => l.trim()).filter(Boolean);
  const shippedLine = [...lines].reverse().find((l) => /\bshipped\b|\bshipment\b/i.test(l));
  const m = shippedLine?.match(tsRe);
  if (!m) return { ...base, order_number: order.number, status: order.status, note: 'Ship date not found in the timeline.', timeline: text };

  const time = m[2] ? (m[2].length === 5 ? `${m[2]}:00` : m[2]) : '00:00:00';
  const shippedAt = new Date(`${m[1]}T${time}Z`);
  const daysSinceShipped = (Date.now() - shippedAt.getTime()) / 86400000;
  if (daysSinceShipped <= 7) {
    return { ...base, order_number: order.number, status: order.status, shipped_on: m[1] };
  }
  return {
    ...base,
    overdue: true,
    order_number: order.number,
    status: order.status,
    shipped_on: m[1],
    days_since_shipped: Math.floor(daysSinceShipped),
    carrier: shippedLine.match(carrierRe)?.[1]?.trim() ?? null,
    tracking_number: shippedLine.match(trackingRe)?.[1] ?? text.match(trackingRe)?.[1] ?? null,
  };
};

const results = await Promise.all(matches.map(check));
if (results.length === 1) return results[0];
return { note: `${results.length} customers match "Priya".`, customers: results };
