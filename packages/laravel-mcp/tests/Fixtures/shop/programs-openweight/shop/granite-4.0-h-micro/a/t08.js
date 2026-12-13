const today = new Date();
const sevenDaysAgo = new Date(today);
sevenDaysAgo.setDate(today.getDate() - 7);

const orders = await tools.list_orders({
  status: "shipped",
  placed_from: sevenDaysAgo.toISOString()
});

if (orders.data.length > 0) {
  const order = orders.data.find((o) => o.updated_at > sevenDaysAgo);
  if (order) {
    return {
      order_number: order.number,
      ship_date: order.placed_at,
      carrier: "N/A",
      tracking_number: "N/A"
    };
  }
}

return "Order status: pending";
