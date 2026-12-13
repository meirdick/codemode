const order_id = 1137;
const [order, itemsRes, refunds] = await Promise.all([
  tools.get_order({ order_id }),
  tools.list_order_items({ order_id }),
  tools.list_refunds({ order_id, limit: 50 }),
]);

if (refunds.data.length > 0) {
  return {
    action: "none",
    reason: "order already has a refund",
    existing_refunds: refunds.data.map((r) => ({ id: r.id, amount_usd: r.amount_cents / 100, status: r.status, reason: r.reason })),
    refundable_usd: order.refundable_cents / 100,
  };
}

const item = itemsRes.items.reduce((best, it) => (!best || it.unit_price_cents > best.unit_price_cents ? it : best), null);
if (!item) return { action: "none", reason: "order has no items", refundable_usd: order.refundable_cents / 100 };

const amount = Math.min(item.unit_price_cents, order.refundable_cents);
if (amount < 1) return { action: "none", reason: `nothing refundable (order status ${order.status})`, refundable_usd: 0 };

const res = await tools.create_refund({
  order_id,
  amount_cents: amount,
  reason: "damaged",
  note: `Customer reports one unit of ${item.name} (${item.sku}) arrived broken. Refund of one unit.`,
});
return {
  action: "refund_created",
  order_number: order.number,
  refund_id: res.refund.id,
  product: { sku: item.sku, name: item.name },
  amount_usd: res.refund.amount_cents / 100,
  status: res.refund.status,
  still_refundable_usd: res.order_refundable_cents / 100,
};
