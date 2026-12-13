const orderId = 1137;
const [order, refunds, items] = await Promise.all([
  tools.get_order({ order_id: orderId }),
  tools.list_refunds({ order_id: orderId, limit: 50 }),
  tools.list_order_items({ order_id: orderId }),
]);
const existing = refunds.data.filter((r) => r.status !== "rejected");
if (existing.length > 0) {
  return {
    action: "none",
    reason: "order already has a refund",
    existing_refunds: existing.map((r) => ({ id: r.id, amount_usd: r.amount_cents / 100, status: r.status, reason: r.reason })),
    refundable_usd: order.refundable_cents / 100,
  };
}
if (items.items.length === 0) return { action: "none", reason: "order has no items", refundable_usd: order.refundable_cents / 100 };
const item = items.items.reduce((best, it) => (it.unit_price_cents > best.unit_price_cents ? it : best));
const amount = Math.min(item.unit_price_cents, order.refundable_cents);
if (amount < 1) return { action: "none", reason: `nothing refundable (order status ${order.status})`, refundable_usd: order.refundable_cents / 100 };
const res = await tools.create_refund({
  order_id: orderId,
  amount_cents: amount,
  reason: "damaged",
  note: `Customer reports one unit of ${item.sku} (${item.name}) arrived broken. Refund of one unit.`,
});
return {
  action: "refund created",
  order_number: order.number,
  refund_id: res.refund.id,
  status: res.refund.status,
  product: { sku: item.sku, name: item.name },
  amount_usd: res.refund.amount_cents / 100,
  still_refundable_usd: res.order_refundable_cents / 100,
};
