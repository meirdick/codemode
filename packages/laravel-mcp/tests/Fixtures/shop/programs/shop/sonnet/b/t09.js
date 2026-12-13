const customers = [];
for (let page = 1; ; page++) {
  const r = await tools.search_customers({ country: "DE", page, per_page: 50 });
  customers.push(...r.data);
  if (page >= r.meta.last_page) break;
}
const recent = new Set();
let cursor;
do {
  const page = await tools.list_orders({ placed_from: "2026-09-01", cursor, limit: 50 });
  for (const o of page.data) recent.add(o.customer_id);
  cursor = page.next_cursor;
} while (cursor);

const lapsed = customers.filter((c) => !recent.has(c.id));
const lasts = await Promise.all(lapsed.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 })));
return lapsed.map((c, i) => {
  const o = lasts[i].data[0];
  return {
    name: c.name,
    email: c.email,
    last_order: o ? o.placed_at.slice(0, 10) : "never ordered",
  };
});
