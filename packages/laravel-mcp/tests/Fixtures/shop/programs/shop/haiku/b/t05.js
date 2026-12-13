const ids = [12, 58, 203, 77];
const cutoff = new Date(Date.now() - 90 * 24 * 60 * 60 * 1000);
const cutoffDay = cutoff.toISOString().slice(0, 10);

const results = await Promise.all(
  ids.map(async (id) => {
    try {
      const customer = await tools.get_customer({ customer_id: id });
      const orders = [];
      let cursor = undefined;
      do {
        const page = await tools.list_orders({ customer_id: id, placed_from: cutoffDay, cursor, limit: 50 });
        orders.push(...page.data);
        cursor = page.next_cursor;
      } while (cursor);
      return {
        id,
        name: customer.name,
        tier: customer.tier,
        orders_last_90_days: orders.length,
      };
    } catch (err) {
      return { id, error: err.message };
    }
  })
);

return results;
