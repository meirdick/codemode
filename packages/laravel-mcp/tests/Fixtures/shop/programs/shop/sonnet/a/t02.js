const orderId = 1137;
const existing = await tools.list_refunds({ order_id: orderId });
if (existing.data.length > 0) {
  const order = await tools.get_order({ order_id: orderId });
  return { action: "none", reason: "order already has a refund", refunds: existing.data, refundable_cents: order.refundable_cents };
}
const { items } = await tools.list_order_items({ order_id: orderId });
const item = items.reduce((a, b) => (b.unit_price_cents > a.unit_price_cents ? b : a));
const res = await tools.create_refund({
  order_id: orderId,
  amount_cents: item.unit_price_cents,
  reason: "damaged",
  note: `One unit of ${item.name} (${item.sku}) arrived broken.`,
});
return {
  action: "refund created",
  refund: res.refund,
  product: { sku: item.sku, name: item.name, unit_price_cents: item.unit_price_cents },
  refundable_cents_left: res.order_refundable_cents,
};
