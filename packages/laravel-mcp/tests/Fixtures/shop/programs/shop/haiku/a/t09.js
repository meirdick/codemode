const customers = [];
let page = 1;
let last = 1;
do {
  const res = await tools.search_customers({ country: "DE", page, per_page: 50 });
  customers.push(...res.data);
  last = res.meta.last_page;
  page += 1;
} while (page <= last);

const lastOrders = await Promise.all(
  customers.map(async (c) => {
    const res = await tools.list_orders({
      customer_id: c.id,
      placed_from: "2026-08-31",
      limit: 1,
    });
    return res.data.length ? res.data[0] : null;
  }),
);

const result = [];
customers.forEach((c, i) => {
  const hasRecent = lastOrders[i] !== null;
  if (hasRecent) return;
  result.push({
    name: c.name,
    email: c.email,
    last_order: "never ordered",
  });
});

return result;
