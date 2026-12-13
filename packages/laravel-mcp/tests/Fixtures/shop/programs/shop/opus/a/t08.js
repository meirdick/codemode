const { data: matches } = await tools.search_customers({ query: "Priya", per_page: 50 });
if (matches.length === 0) return { error: "no customer named Priya" };

const latest = await Promise.all(matches.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 }).then((r) => r.data[0] ?? null)));
const cands = matches.map((c, i) => ({ c, o: latest[i] })).filter((x) => x.o);
if (cands.length === 0) return { customers: matches.map((c) => c.name), error: "no orders" };
if (matches.length > 1) console.warn(`${matches.length} customers match Priya: ${matches.map((c) => `${c.name} (${c.id})`).join(", ")}`);

return Promise.all(cands.map(async ({ c, o }) => {
  const base = { customer: c.name, customer_id: c.id, order_number: o.number, status: o.status };
  if (o.status !== "shipped") return base;
  const tl = await tools.get_order_timeline({ order_id: o.id });
  const text = typeof tl === "string" ? tl : JSON.stringify(tl);
  const line = text.split("\n").find((l) => /ship/i.test(l));
  const ts = line?.match(/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?Z?/)?.[0];
  if (!ts) return { ...base, note: "ship event not found", timeline: text };
  const shippedAt = new Date(ts.replace(" ", "T").replace(/([^Z])$/, "$1Z"));
  const days = (Date.now() - shippedAt) / 86400000;
  if (days <= 7) return { ...base, shipped_on: shippedAt.toISOString().slice(0, 10), days_since_ship: Math.round(days * 10) / 10 };
  const carrier = line.match(/(?:via|carrier[:=]?|with|by)\s+([A-Za-z][A-Za-z0-9 &.-]*?)(?=\s*(?:[,;(]|tracking|$))/i)?.[1]?.trim() ?? null;
  const tracking = line.match(/tracking(?:\s*(?:number|no\.?|#))?[:\s#]*([A-Za-z0-9-]+)/i)?.[1] ?? null;
  return { ...base, chase: true, shipped_on: shippedAt.toISOString().slice(0, 10), days_since_ship: Math.round(days * 10) / 10, carrier, tracking_number: tracking, ship_event: line.trim() };
}));
