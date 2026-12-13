const customerIds = [12, 58, 203, 77];
const placedFrom = "2026-09-02";

const results = await Promise.all(customerIds.map(async (id) => {
  const customer = await tools.get_customer({ customer_id: id });
  
  let orderCount = 0;
  let cursor = null;
  
  while (true) {
    const ordersPage = await tools.list_orders({
      customer_id: id,
      placed_from: placedFrom,
      cursor: cursor,
      limit: 50
    });
    
    orderCount += ordersPage.data.length;
    cursor = ordersPage.next_cursor;
    
    if (!cursor) break;
  }
  
  return {
    name: customer.name,
    tier: customer.tier,
    order_count: orderCount
  };
}));

return results;
