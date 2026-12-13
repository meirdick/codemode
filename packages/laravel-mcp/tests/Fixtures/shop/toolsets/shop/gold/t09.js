// Customers in Germany with no order since 2026-08-31.
const customers = [];
let page = 1;
let lastPage = 1;
do {
  const res = await tools.search_customers({ country: 'DE', page, per_page: 50 });
  customers.push(...res.data);
  lastPage = res.meta.last_page;
  page += 1;
} while (page <= lastPage);

const latest = await Promise.all(customers.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 })));
const result = [];
customers.forEach((c, i) => {
  const last = latest[i].data[0];
  const lastDate = last ? last.placed_at.slice(0, 10) : null;
  if (lastDate === null || lastDate <= '2026-08-31') {
    result.push({ name: c.name, email: c.email, last_order: lastDate ?? 'never ordered' });
  }
});
return result;
