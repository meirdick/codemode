const customers = await tools.search_customers({
  query: "12",
  page: 1,
  per_page: 1,
});
const customers2 = await tools.search_customers({
  query: "58",
  page: 1,
  per_page: 1,
});
const customers3 = await tools.search_customers({
  query: "203",
  page: 1,
  per_page: 1,
});
const customers4 = await tools.search_customers({
  query: "77",
  page: 1,
  per_page: 1,
});

const result = [
  ...customers.data,
  ...customers2.data,
  ...customers3.data,
  ...customers4.data,
]
.filter(c => c.id >= 12 && c.id <= 77)
.map(c => ({
  name: c.name,
  tier: c.tier,
  order_count: await tools.list_orders({ customer_id: c.id, placed_from: "2026-09-02" }).then(o => o.data.length),
}));

return result;
