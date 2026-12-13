// Priya's latest order: if shipped more than 7 days ago and not delivered, return tracking details.
const today = '2026-12-01';
const found = await tools.search_customers({ query: 'priya' });
if (found.data.length === 0) return { error: 'No customer named Priya found.' };
if (found.data.length > 1) {
  return { error: 'More than one customer named Priya.', candidates: found.data.map((c) => ({ id: c.id, name: c.name, email: c.email })) };
}
const customer = found.data[0];
const { data } = await tools.list_orders({ customer_id: customer.id, limit: 1 });
if (data.length === 0) return { customer: customer.name, message: 'This customer has no orders.' };
const order = data[0];

if (order.status !== 'shipped') {
  return { customer: customer.name, order: order.number, status: order.status };
}
const timeline = await tools.get_order_timeline({ order_id: order.id });
const shippedLine = timeline.split('\n').find((l) => l.includes(' shipped '));
const shipDate = shippedLine.slice(0, 10);
const m = /carrier (\S+), tracking (\S+)/.exec(shippedLine);
const daysSince = Math.floor((Date.parse(today) - Date.parse(shipDate)) / 86400000);

if (daysSince <= 7) {
  return { customer: customer.name, order: order.number, status: order.status, shipped: shipDate, days_since_shipping: daysSince };
}
return {
  customer: customer.name,
  order: order.number,
  status: order.status,
  shipped: shipDate,
  days_since_shipping: daysSince,
  carrier: m[1],
  tracking: m[2],
};
