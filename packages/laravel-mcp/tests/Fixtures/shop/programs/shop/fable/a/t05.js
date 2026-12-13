const ids = [12, 58, 203, 77];
const since = new Date(Date.now() - 90 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10);

const countOrders = async (customerId) => {
  let count = 0;
  let cursor;
  do {
    const page = await tools.list_orders({
      customer_id: customerId,
      placed_from: since,
      limit: 50,
      ...(cursor ? { cursor } : {}),
    });
    count += page.data.length;
    cursor = page.next_cursor;
  } while (cursor);
  return count;
};

const results = await Promise.all(
  ids.map(async (id) => {
    let customer;
    try {
      customer = await tools.get_customer({ customer_id: id });
    } catch (error) {
      return { customer_id: id, found: false, error: error.message };
    }
    const orders = await countOrders(id);
    return { customer_id: id, found: true, name: customer.name, tier: customer.tier, orders_last_90_days: orders };
  }),
);

return { since, customers: results };
