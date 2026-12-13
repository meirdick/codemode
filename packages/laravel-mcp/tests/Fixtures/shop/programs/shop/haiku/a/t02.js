const order = await tools.get_order({ order_id: 1137 });
const refunds = await tools.list_refunds({ order_id: 1137, limit: 50 });

const hasRefund = refunds.data.length > 0 || order.refunded_cents > 0;
if (hasRefund) {
  return {
    action: "none",
    reason: "order already has a refund",
    refundable_cents: order.refundable_cents,
  };
}

const { items } = await tools.list_order_items({ order_id: 1137 });
const mostExpensive = items.reduce((best, item) =>
  item.unit_price_cents > best.unit_price_cents ? item : best,
);

const created = await tools.create_refund({
  order_id: 1137,
  amount_cents: mostExpensive.unit_price_cents,
  reason: "damaged",
  note: `One unit of ${mostExpensive.sku} arrived damaged.`,
});

const updated = await tools.get_order({ order_id: 1137 });

return {
  action: "refund_created",
  refund_id: created.refund.id,
  product: mostExpensive.name,
  refunded_dollars: created.refund.amount_cents / 100,
  refundable_dollars: updated.refundable_cents / 100,
};
