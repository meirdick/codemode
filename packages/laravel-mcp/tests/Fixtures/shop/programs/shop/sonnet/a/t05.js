const ids = [12, 58, 203, 77];
const since = new Date(Date.now() - 90 * 86400000).toISOString().slice(0, 10);
const results = await Promise.all(ids.map(async (id) => {
  let cust;
  try {
    cust = await tools.get_customer({ customer_id: id });
  } catch (e) {
    return { customer_id: id, found: false, error: e.message };
  }
  let count = 0;
  let cursor;
  do {
    const r = await tools.list_orders({ customer_id: id, placed_from: since, limit: 50, cursor });
    count += r.data.length;
    cursor = r.next_cursor;
  } while (cursor);
  return { customer_id: id, found: true, name: cust.name, tier: cust.tier, orders_last_90_days: count };
}));
return results;
