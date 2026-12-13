const customers = [];
for (let page = 1; ; page++) {
  const r = await tools.search_customers({ country: "DE", per_page: 50, page });
  customers.push(...r.data);
  if (page >= r.meta.last_page) break;
}

const recent = new Set();
let cursor;
do {
  const r = await tools.list_orders({ placed_from: "2026-09-01", limit: 50, cursor });
  for (const o of r.data) recent.add(o.customer_id);
  cursor = r.next_cursor;
} while (cursor);

const inactive = customers.filter((c) => !recent.has(c.id));
const last = await Promise.all(inactive.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 }).then((r) => r.data[0] ?? null)));
return inactive.map((c, i) => ({
  name: c.name,
  email: c.email,
  last_order_date: last[i] ? last[i].placed_at.slice(0, 10) : null,
  note: last[i] ? undefined : "never ordered",
}));
