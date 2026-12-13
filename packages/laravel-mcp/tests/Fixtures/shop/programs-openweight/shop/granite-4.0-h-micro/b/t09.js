const customers = await tools.search_customers({
  country: "DE",
  created_from: "2026-08-31",
  per_page: 100,
});
const lastOrders = await Promise.all(
  customers.data.map(async (c) => {
    const order = await tools.get_order({ order_id: c.id });
    return { ...c, last_order: order };
  })
);
const result = customers.data
  .filter((c) => !lastOrders.some((o) => o.id === c.id))
  .map((c) => ({
    name: c.name,
    email: c.email,
    last_order: c.id === null ? "never ordered" : c.last_order.placed_at,
  }));
return { result };
