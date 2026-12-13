const found = await tools.search_customers({ query: "Priya", per_page: 50 });
if (found.data.length === 0) {
  return { error: "no customer named Priya" };
}

const orderLists = await Promise.all(
  found.data.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 }))
);

const latest = orderLists
  .flatMap((l) => l.data)
  .sort((a, b) => (a.placed_at < b.placed_at ? 1 : -1))[0];

if (!latest) {
  return { error: "no orders for Priya" };
}

const cutoff = new Date(Date.now() - 7 * 86400000);
const shippedAt = new Date(latest.updated_at);

const timeline = await tools.get_order_timeline({ order_id: latest.id });
const text = String(timeline);
const shipLine = text.split("\n").find((l) => l.toLowerCase().includes("shipped")) || "";
const trackMatch = shipLine.match(/tracking[^A-Za-z0-9]*([A-Za-z0-9]+)/i);
const carrierMatch = shipLine.match(/carrier[^A-Za-z]*([A-Za-z ]+)/i);
const shipDate = shipLine.slice(0, 10);

if (latest.status !== "shipped" || shippedAt > cutoff) {
  return { order: latest.number, status: latest.status };
}

return {
  order: latest.number,
  ship_date: shipDate,
  carrier: carrierMatch ? carrierMatch[1].trim() : null,
  tracking_number: trackMatch ? trackMatch[1] : null,
};
