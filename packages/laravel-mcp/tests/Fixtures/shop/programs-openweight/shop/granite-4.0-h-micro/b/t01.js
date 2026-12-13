const customers = await tools.search_customers({
  query: "",
  country: "",
  created_from: "2026-11-01",
  created_to: "2026-11-30",
  per_page: 50,
});
const orders = await Promise.all(
  customers.data.map(async (customer) => {
    const orderIds = await tools.list_orders({
      customer_id: customer.id,
      placed_from: "2026-11-01",
      placed_to: "2026-11-30",
      limit: 50,
    });
    const orderIdsArray = orderIds.data.map((o) => o.id);
    const orderSums = await Promise.all(
      orderIdsArray.map(async (orderId) => {
        const order = await tools.get_order({ order_id: orderId });
        return {
          order_id: orderId,
          amount_cents: order.total_cents,
        };
      })
    );
    const sums = orderSums.reduce((acc, cur) => ({ ...acc, [cur.order_id]: cur.amount_cents }), {});
    return {
      id: customer.id,
      name: customer.name,
      email: customer.email,
      orders: Object.keys(sums).length,
      total_cents: Object.values(sums).reduce((a, c) => a + c, 0),
    };
  })
);
const sorted = customers.data
  .map((c) => ({ ...c, total_dollars: (c.total_cents / 100).toFixed(2) }))
  .sort((a, b) => b.total_orders - a.total_orders)
  .slice(0, 5);
return { customers: sorted };
