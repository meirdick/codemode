const november = "2026-11";
const result = await tools.sales_summary({
  from: november,
  to: november,
  group_by: "customer"
});
const customers = result.rows
  .filter((c) => c.orders > 0 && c.orders !== null)
  .sort((a, b) => b.orders - a.orders);
const top5 = customers.slice(0, 5);
return {
  top_customers: top5.map((c) => ({
    name: c.data.name,
    email: c.data.email,
    orders: c.orders,
    spend: (c.revenue_cents / 100).toFixed(2)
  }))
};
