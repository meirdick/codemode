const order = await tools.get_order({ order_id: 1137 });

const existing = await tools.list_refunds({ order_id: 1137 });
const alreadyRefunded = existing.data.some((r) => r.status === "pending" || r.status === "approved");

if (alreadyRefunded) {
  return {
    action: "none",
    reason: "order already has a refund",
    refundable_cents: order.refundable_cents,
  };
}

const items = await tools.list_order_items({ order_id: 1137 });
const sorted = [...items.items].sort((a, b) => b.unit_price_cents - a.unit_price_cents);
const target = sorted[0];

const created = await tools.create_refund({
  order_id: 1137,
  amount_cents: target.unit_price_cents,
  reason: "damaged",
  note: `One unit of ${target.sku} (${target.name}) arrived broken.`,
});

return {
  action: "refund_created",
  refund_id: created.refund.id,
  product: target.name,
  sku: target.sku,
  amount_cents: created.refund.amount_cents,
  refund_status: created.refund.status,
  refundable_cents_remaining: created.order_refundable_cents,
};
