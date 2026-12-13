const customers = await tools.search_customers({
  query: "",
  country: "",
  tier: "",
  created_from: "2026-09-02",
  created_to: "2026-12-01",
  page: 1,
  per_page: 100,
});

const ids = [12, 58, 203, 77];
const orderCounts = await Promise.all(ids.map(async (id) => {
  const customer = customers.data.find((c) => c.id === id);
  if (!customer) return null;
  const orders = await tools.list_orders({
    status: "paid",
    customer_id: customer.id,
    placed_from: "2026-09-02",
    cursor: null,
    limit: 100,
  });
  return {
    name: customer.name,
    tier: customer.tier,
    order_count: orders.data.length,
  };
}));

return orderCounts;
