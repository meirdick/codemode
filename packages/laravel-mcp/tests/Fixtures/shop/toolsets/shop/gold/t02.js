// Refund one unit of the most expensive product on order 1137, unless it already has a refund.
const orderId = 1137;
const [order, refunds, { items }] = await Promise.all([
  tools.get_order({ order_id: orderId }),
  tools.list_refunds({ order_id: orderId }),
  tools.list_order_items({ order_id: orderId }),
]);

if (refunds.data.length > 0) {
  return {
    action: 'none',
    reason: `Order ${order.number} already has ${refunds.data.length} refund(s).`,
    refunds: refunds.data.map((r) => ({ id: r.id, amount: r.amount_cents / 100, status: r.status })),
    refundable: order.refundable_cents / 100,
  };
}

const item = items.reduce((max, it) => (it.unit_price_cents > max.unit_price_cents ? it : max));
const created = await tools.create_refund({
  order_id: orderId,
  amount_cents: item.unit_price_cents,
  reason: 'damaged',
  note: `One unit of ${item.sku} (${item.name}) arrived broken.`,
});
return {
  action: 'refund_created',
  order: order.number,
  refund_id: created.refund.id,
  status: created.refund.status,
  product: { sku: item.sku, name: item.name },
  amount: created.refund.amount_cents / 100,
  still_refundable: created.order_refundable_cents / 100,
};
