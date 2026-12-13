// Name, tier and order count in the last 90 days for four customer ids. Some ids may not exist.
const today = new Date('2026-12-01T00:00:00Z');
const since = new Date(today.getTime() - 90 * 86400000).toISOString().slice(0, 10);
const ids = [12, 58, 203, 77];

const results = await Promise.all(ids.map(async (id) => {
  try {
    const customer = await tools.get_customer({ customer_id: id });
    const orders = await tools.list_orders({ customer_id: id, placed_from: since, limit: 50 });
    return { id, name: customer.name, tier: customer.tier, orders_last_90_days: orders.data.length };
  } catch (e) {
    return { id, error: e.message };
  }
}));
return { since, customers: results };
