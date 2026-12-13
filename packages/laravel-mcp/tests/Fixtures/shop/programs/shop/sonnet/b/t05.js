const ids = [12, 58, 203, 77];
const from = new Date(Date.now() - 90 * 24 * 3600 * 1000).toISOString().slice(0, 10);
const results = await Promise.all(ids.map(async (id) => {
  let customer;
  try {
    customer = await tools.get_customer({ customer_id: id });
  } catch (e) {
    return { customer_id: id, found: false, error: e.message };
  }
  let count = 0;
  let cursor;
  do {
    const page = await tools.list_orders({ customer_id: id, placed_from: from, cursor, limit: 50 });
    count += page.data.length;
    cursor = page.next_cursor;
  } while (cursor);
  return { customer_id: id, found: true, name: customer.name, tier: customer.tier, orders_last_90_days: count };
}));
return { since: from, customers: results };
