const ids = [12, 58, 203, 77];
const since = new Date(Date.now() - 90 * 86400000).toISOString().slice(0, 10);
async function countOrders(customerId) {
  let n = 0;
  let cursor;
  do {
    const page = await tools.list_orders({ customer_id: customerId, placed_from: since, limit: 50, cursor });
    n += page.data.length;
    cursor = page.next_cursor;
  } while (cursor);
  return n;
}
const results = await Promise.all(ids.map(async (id) => {
  try {
    const [c, n] = await Promise.all([tools.get_customer({ customer_id: id }), countOrders(id)]);
    return { customer_id: id, name: c.name, tier: c.tier, orders_last_90_days: n };
  } catch (e) {
    return { customer_id: id, error: e.message };
  }
}));
return { since, customers: results };
