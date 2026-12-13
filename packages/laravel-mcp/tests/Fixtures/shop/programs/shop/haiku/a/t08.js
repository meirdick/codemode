const found = await tools.search_customers({ query: "Priya", per_page: 50 });

if (found.data.length === 0) {
  return { found: false, message: "No customer named Priya." };
}

const customerIds = found.data.map((c) => c.id);
const orderLists = await Promise.all(
  customerIds.map((id) => tools.list_orders({ customer_id: id, limit: 50 })),
);

const allOrders = orderLists.flatMap((r) => r.data);
allOrders.sort((a, b) => Date.parse(b.placed_at) - Date.parse(a.placed_at));
const latest = allOrders[0];

if (!latest) {
  return { found: true, message: "Priya has no orders." };
}

const timeline = String(await tools.get_order_timeline({ order_id: latest.id }));
const shipLine = timeline.split("\n").find((l) => /shipment/i.test(l)) ?? "";
const carrier = shipLine.match(/carrier[:=]\s*([A-Za-z0-9 _-]+?)[,;)]/i)?.[1]?.trim() ?? null;
const tracking = shipLine.match(/tracking[^:=]*[:=]\s*([A-Za-z0-9]+)/i)?.[1] ?? null;
const shipDate = shipLine.match(/(\d{4}-\d{2}-\d{2})/)?.[1] ?? null;

const shippedMoreThan7Days =
  shipDate !== null &&
  Date.parse("2026-12-11") - Date.parse(shipDate) > 7 * 86400000;
const delivered = latest.status === "delivered";

if (shippedMoreThan7Days && !delivered) {
  return {
    order_number: latest.number,
    ship_date: shipDate,
    carrier,
    tracking_number: tracking,
  };
}

return { order_number: latest.number, status: latest.status };
