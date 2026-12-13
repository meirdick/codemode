const customers = await tools.search_customers({
  country: "DE",
  created_from: "2026-08-31",
  per_page: 100,
});
const lastOrders = await Promise.all(
  customers.data.map(async (c) => {
    const order = await tools.get_order({ order_id: c.id });
    return { id: c.id, name: c.name, email: c.email, last_order: order.id || "never" };
  })
);
return {
  customers: lastOrders,
};
