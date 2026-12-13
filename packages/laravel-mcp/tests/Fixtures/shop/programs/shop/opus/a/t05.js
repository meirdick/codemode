const ids = [12, 58, 203, 77];
const from = new Date(Date.now() - 90 * 86400000).toISOString().slice(0, 10);

async function countOrders(customer_id) {
  let n = 0;
  let cursor;
  do {
    const page = await tools.list_orders({ customer_id, placed_from: from, limit: 50, cursor });
    n += page.data.length;
    cursor = page.next_cursor;
  } while (cursor);
  return n;
}

return Promise.all(ids.map(async (id) => {
  try {
    const [c, orders] = await Promise.all([tools.get_customer({ customer_id: id }), countOrders(id)]);
    return { customer_id: id, name: c.name, tier: c.tier, orders_last_90_days: orders, since: from };
  } catch (err) {
    return { customer_id: id, error: err.message };
  }
}));
