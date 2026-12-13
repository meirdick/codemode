const found = await tools.search_customers({ query: "Priya", per_page: 50 });
if (found.data.length === 0) return { error: "no customer named Priya" };
if (found.data.length > 1) console.log(`several matches: ${found.data.map((c) => `${c.id} ${c.name}`).join("; ")}`);
const latestPer = await Promise.all(found.data.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 })));
let order = null;
let customer = null;
latestPer.forEach((p, i) => {
  const o = p.data[0];
  if (o && (!order || o.placed_at > order.placed_at)) { order = o; customer = found.data[i]; }
});
if (!order) return { customer: found.data.map((c) => c.name), error: "no orders found" };

const tl = await tools.get_order_timeline({ order_id: order.id });
const text = typeof tl === "string" ? tl : JSON.stringify(tl);
let shippedAt = null, carrier = null, tracking = null;
for (const line of text.split("\n")) {
  if (/ship/i.test(line)) {
    const ts = line.match(/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?Z?/);
    if (ts) shippedAt = new Date(ts[0].replace(" ", "T").replace(/Z?$/, "Z"));
    const c = line.match(/(?:carrier[:=]?\s*|via\s+|with\s+)([A-Za-z][A-Za-z0-9 &.-]*?)(?=\s*(?:[,;()]|tracking|$))/i);
    if (c) carrier = c[1].trim();
    const t = line.match(/tracking(?:\s*(?:number|no\.?|#))?[:=\s#]*([A-Za-z0-9-]+)/i);
    if (t) tracking = t[1];
  }
}
const daysSinceShip = shippedAt ? (Date.now() - shippedAt.getTime()) / 86400000 : null;
if (order.status === "shipped" && daysSinceShip !== null && daysSinceShip > 7) {
  return {
    customer: customer.name,
    chase: true,
    order_number: order.number,
    ship_date: shippedAt.toISOString().slice(0, 10),
    days_since_ship: Math.floor(daysSinceShip),
    carrier,
    tracking_number: tracking,
  };
}
return {
  customer: customer.name,
  chase: false,
  order_number: order.number,
  status: order.status,
  ship_date: shippedAt ? shippedAt.toISOString().slice(0, 10) : null,
};
