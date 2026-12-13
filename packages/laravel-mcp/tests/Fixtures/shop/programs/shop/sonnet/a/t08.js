const found = await tools.search_customers({ query: "Priya", per_page: 50 });
if (found.data.length === 0) return { error: "no customer named Priya" };
const withOrders = await Promise.all(found.data.map(async (c) => {
  const r = await tools.list_orders({ customer_id: c.id, limit: 1 });
  return { customer: c, order: r.data[0] };
}));
const candidates = withOrders.filter((x) => x.order);
if (candidates.length === 0) return { customers: found.data.map((c) => c.name), error: "no orders" };
candidates.sort((a, b) => b.order.placed_at.localeCompare(a.order.placed_at));
const { customer, order } = candidates[0];
if (order.status !== "shipped") {
  return { customer: customer.name, order: order.number, status: order.status, note: "not in shipped state" };
}
const tl = await tools.get_order_timeline({ order_id: order.id });
const lines = String(typeof tl === "string" ? tl : JSON.stringify(tl)).split("\n");
const line = lines.find((l) => /ship/i.test(l) && /carrier|tracking/i.test(l)) || lines.find((l) => /ship/i.test(l));
const date = (line.match(/\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?Z?)?/) || [])[0];
const carrier = (line.match(/carrier[:= ]+"?([A-Za-z0-9 ]+?)(?:[,;")]|\s+tracking|$)/i) || [])[1];
const tracking = (line.match(/tracking(?: number| no\.?)?[:= #]+"?([A-Za-z0-9-]+)/i) || [])[1];
const shippedAt = new Date(date.includes("T") ? date : date.replace(" ", "T") + "Z");
const daysAgo = (Date.now() - shippedAt) / 86400000;
if (daysAgo > 7) {
  return { customer: customer.name, order: order.number, ship_date: date, carrier, tracking_number: tracking, days_since_shipped: Math.floor(daysAgo) };
}
return { customer: customer.name, order: order.number, status: order.status, ship_date: date, days_since_shipped: Math.floor(daysAgo) };
