const CUTOFF = '2026-09-01T00:00:00Z';

const customers = [];
let page = 1;
while (true) {
  const res = await tools.search_customers({ country: 'DE', page, per_page: 50 });
  customers.push(...res.data);
  if (page >= res.meta.last_page) break;
  page += 1;
}

// Orders come newest first, so one record per customer gives the last order.
const lastOrders = await Promise.all(
  customers.map(async (c) => {
    const { data } = await tools.list_orders({ customer_id: c.id, limit: 1 });
    return data[0] ?? null;
  }),
);

const cutoff = new Date(CUTOFF).getTime();
const inactive = [];
customers.forEach((c, i) => {
  const last = lastOrders[i];
  if (last && new Date(last.placed_at).getTime() >= cutoff) return;
  inactive.push({
    name: c.name,
    email: c.email,
    last_order_date: last ? last.placed_at.slice(0, 10) : null,
    last_order: last ? last.placed_at.slice(0, 10) : 'never ordered',
  });
});
inactive.sort((a, b) => (a.last_order_date ?? '').localeCompare(b.last_order_date ?? '') || a.name.localeCompare(b.name));

return {
  german_customers: customers.length,
  inactive_count: inactive.length,
  customers: inactive.map(({ name, email, last_order }) => ({ name, email, last_order })),
};
