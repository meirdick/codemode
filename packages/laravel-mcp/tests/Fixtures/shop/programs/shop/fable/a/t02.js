const orderId = 1137;
const [order, refunds, lines] = await Promise.all([
  tools.get_order({ order_id: orderId }),
  tools.list_refunds({ order_id: orderId, limit: 50 }),
  tools.list_order_items({ order_id: orderId }),
]);

if (refunds.data.length > 0) {
  return {
    action: 'none',
    reason: 'Order already has a refund',
    order_number: order.number,
    existing_refunds: refunds.data.map((r) => ({
      id: r.id,
      amount_usd: r.amount_cents / 100,
      reason: r.reason,
      status: r.status,
      created_at: r.created_at,
    })),
    refundable_usd: order.refundable_cents / 100,
  };
}

const item = [...lines.items].sort((a, b) => b.unit_price_cents - a.unit_price_cents)[0];
if (!item) {
  return { action: 'none', reason: 'Order has no line items', order_number: order.number, refundable_usd: order.refundable_cents / 100 };
}

try {
  const result = await tools.create_refund({
    order_id: orderId,
    amount_cents: item.unit_price_cents,
    reason: 'damaged',
    note: `Customer reports one unit of ${item.sku} (${item.name}) arrived broken. Refund of one unit.`,
  });
  return {
    action: 'refund_created',
    order_number: order.number,
    refund_id: result.refund.id,
    refund_status: result.refund.status,
    product: { sku: item.sku, name: item.name },
    amount_usd: result.refund.amount_cents / 100,
    refundable_usd: result.order_refundable_cents / 100,
  };
} catch (error) {
  return {
    action: 'failed',
    error: error.message,
    order_number: order.number,
    order_status: order.status,
    product: { sku: item.sku, name: item.name },
    attempted_amount_usd: item.unit_price_cents / 100,
    refundable_usd: order.refundable_cents / 100,
  };
}
