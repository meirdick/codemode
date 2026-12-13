const found = await tools.search_customers({ query: "Priya", per_page: 50 });
if (found.data.length === 0) return { error: "no customer matching Priya" };
const latest = [];
for (const c of found.data) {
  const r = await tools.list_orders({ customer_id: c.id, limit: 1 });
  if (r.data.length) latest.push({ customer: c, order: r.data[0] });
}
if (latest.length === 0) return { error: "no orders for customers named Priya", customers: found.data.map((c) => c.name) };
latest.sort((a, b) => new Date(b.order.placed_at) - new Date(a.order.placed_at));
const { customer, order } = latest[0];
const note = found.data.length > 1 ? { other_matches: found.data.map((c) => c.name + " <" + c.email + ">") } : {};
if (order.status !== "shipped") {
  return { customer: customer.name, order: order.number, status: order.status, ...note };
}
const tl = await tools.get_order_timeline({ order_id: order.id });
const text = typeof tl === "string" ? tl : JSON.stringify(tl);
const line = text.split("\n").find((l) => /shipped|shipment/i.test(l)) || "";
const ts = line.match(/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:Z| UTC)?/);
let shipDate = null;
if (ts) {
  let t = ts[0].replace(" UTC", "").replace(" ", "T");
  if (!/Z$/.test(t)) t += "Z";
  shipDate = new Date(t);
}
const carrier = (line.match(/carrier[:=\s]+"?([A-Za-z0-9][A-Za-z0-9 ]*?)"?(?:[,;)\]]|\s+tracking|\s+\(|$)/i) || [])[1] || null;
const tracking = (line.match(/tracking(?:\s*(?:number|no\.?|#))?[:=\s]+"?([A-Za-z0-9-]+)/i) || [])[1] || null;
const daysAgo = shipDate ? (Date.now() - shipDate.getTime()) / 86400000 : null;
if (daysAgo !== null && daysAgo > 7) {
  return { customer: customer.name, order: order.number, ship_date: shipDate.toISOString().slice(0, 10), carrier, tracking_number: tracking, days_since_shipped: Math.floor(daysAgo), ...note };
}
return { customer: customer.name, order: order.number, status: order.status, shipped_line: line, days_since_shipped: daysAgo, chase: false, ...note };
