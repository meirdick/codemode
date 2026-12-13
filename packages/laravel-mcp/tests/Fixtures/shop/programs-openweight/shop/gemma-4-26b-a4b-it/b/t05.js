const ids = [12, 58, 203, 77];
const results = await Promise.all(ids.map(async (id) => {
  const customer = await tools.get_customer({ customer_id: id });
  
  let orderCount = 0;
  let cursor = null;
  // Today is 2026-12-01. 90 days ago is 2026-09-03.
  const placedFrom = '2026-09-03';
  
  while (true) {
    const response = await tools.list_orders({
      customer_id: id,
      placed_from: placedFrom,
      cursor: cursor,
      limit: 50
    });
    orderCount += response.data.length;
    cursor = response.next_cursor;
    if (!cursor) break;
  }

  return {
    name: customer.name,
    tier: customer.tier,
    order_count: orderCount
  };
}));

return results;
