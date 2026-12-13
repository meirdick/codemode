const customers = [];
for (let page = 1, last = 1; page <= last; page++) {
  const r = await tools.search_customers({ country: "DE", page, per_page: 50 });
  customers.push(...r.data);
  last = r.meta.last_page;
}
const cutoff = "2026-08-31";
const rows = await Promise.all(customers.map(async (c) => {
  const r = await tools.list_orders({ customer_id: c.id, limit: 1 });
  const last = r.data[0];
  return { name: c.name, email: c.email, last_order_date: last ? last.placed_at.slice(0, 10) : null };
}));
return rows
  .filter((r) => r.last_order_date === null || r.last_order_date <= cutoff)
  .map((r) => ({ ...r, last_order_date: r.last_order_date ?? "never ordered" }));
