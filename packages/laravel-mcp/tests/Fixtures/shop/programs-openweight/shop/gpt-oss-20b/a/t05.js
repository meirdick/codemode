await (async () => {
  const customers = [12, 58, 203, 77];
  const results = await Promise.all(customers.map(async (cid) => {
    const customer = await tools.get_customer({ customer_id: cid });
    let cursor;
    let count = 0;
    do {
      const resp = await tools.list_orders({
        customer_id: cid,
        placed_from: "2026-09-02",
        limit: 50,
        cursor
      });
      count += resp.data.length;
      cursor = resp.next_cursor;
    } while (cursor);
    return {
      id: cid,
      name: customer.name,
      tier: customer.tier,
      order_count: count
    };
  }));
  return results;
})();
