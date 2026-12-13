const ids = [12, 58, 203, 77];
const since = "2026-09-12";
const until = "2026-12-11";

const results = await Promise.all(
  ids.map(async (id) => {
    try {
      const customer = await tools.get_customer({ customer_id: id });
      const orders = await tools.list_orders({
        customer_id: id,
        placed_from: since,
        placed_to: until,
        limit: 50,
      });
      return {
        id,
        name: customer.name,
        tier: customer.tier,
        orders_last_90_days: orders.data.length,
      };
    } catch (err) {
      return { id, error: err.message };
    }
  }),
);

return results;
