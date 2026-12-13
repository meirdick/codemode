const ids = [12, 58, 203, 77];
const today = new Date();
const from = new Date(today.getTime() - 90 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10);

async function countOrders(customerId) {
  let count = 0;
  let cursor;
  do {
    const page = await tools.list_orders({
      customer_id: customerId,
      placed_from: from,
      limit: 50,
      ...(cursor ? { cursor } : {}),
    });
    count += page.data.length;
    cursor = page.next_cursor;
  } while (cursor);
  return count;
}

const customers = await Promise.all(
  ids.map(async (id) => {
    let customer;
    try {
      customer = await tools.get_customer({ customer_id: id });
    } catch (e) {
      return { customer_id: id, found: false, error: e.message };
    }
    try {
      const orders = await countOrders(id);
      return { customer_id: id, found: true, name: customer.name, tier: customer.tier, orders_last_90_days: orders };
    } catch (e) {
      return { customer_id: id, found: true, name: customer.name, tier: customer.tier, orders_last_90_days: null, error: e.message };
    }
  })
);

return { since: from, until: today.toISOString().slice(0, 10), customers };
