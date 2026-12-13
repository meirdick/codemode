const customers = [];
let page = 1;
while (true) {
  const res = await tools.search_customers({ country: "DE", per_page: 50, page });
  customers.push(...res.data);
  if (page >= res.meta.last_page) break;
  page++;
}
const latest = await Promise.all(customers.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 })));
const out = [];
customers.forEach((c, i) => {
  const o = latest[i].data[0];
  if (!o) {
    out.push({ name: c.name, email: c.email, last_order: null, note: "never ordered" });
  } else if (o.placed_at.slice(0, 10) <= "2026-08-31") {
    out.push({ name: c.name, email: c.email, last_order: o.placed_at.slice(0, 10) });
  }
});
return out;
