const orderId = 1137;
const order = await tools.get_order({ order_id: orderId });
const refunds = await tools.list_refunds({ order_id: orderId });
if (refunds.data.length > 0) {
  return {
    action: "none",
    reason: "order already has a refund",
    order: order.number,
    refunds: refunds.data.map((r) => ({ id: r.id, amount_cents: r.amount_cents, status: r.status })),
    refundable_cents: order.refundable_cents,
  };
}
const { items } = await tools.list_order_items({ order_id: orderId });
const top = items.reduce((best, it) => (it.unit_price_cents > best.unit_price_cents ? it : best), items[0]);
const amount = Math.min(top.unit_price_cents, order.refundable_cents);
const res = await tools.create_refund({
  order_id: orderId,
  amount_cents: amount,
  reason: "damaged",
  note: "Customer reports one unit of " + top.name + " (" + top.sku + ") arrived broken.",
});
return {
  action: "refund created",
  order: order.number,
  product: top.name,
  sku: top.sku,
  refund_id: res.refund.id,
  refund_status: res.refund.status,
  refund_usd: amount / 100,
  still_refundable_usd: res.order_refundable_cents / 100,
};
