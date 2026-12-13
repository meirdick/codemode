const orderId = 1137;

async function allRefunds() {
  const out = [];
  let cursor;
  do {
    const page = await tools.list_refunds({ order_id: orderId, limit: 50, ...(cursor ? { cursor } : {}) });
    out.push(...page.data);
    cursor = page.next_cursor;
  } while (cursor);
  return out;
}

const [order, refunds, itemsRes] = await Promise.all([
  tools.get_order({ order_id: orderId }),
  allRefunds(),
  tools.list_order_items({ order_id: orderId }),
]);

if (refunds.length > 0) {
  return {
    action: 'none',
    reason: 'The order already has a refund.',
    order_number: order.number,
    order_status: order.status,
    existing_refunds: refunds.map((r) => ({
      id: r.id,
      amount_usd: r.amount_cents / 100,
      reason: r.reason,
      status: r.status,
      created_at: r.created_at,
    })),
    refundable_usd: order.refundable_cents / 100,
  };
}

const items = itemsRes.items.slice().sort((a, b) => b.unit_price_cents - a.unit_price_cents);
if (items.length === 0) {
  return {
    action: 'none',
    reason: 'The order has no line items.',
    order_number: order.number,
    refundable_usd: order.refundable_cents / 100,
  };
}
const item = items[0];

try {
  const res = await tools.create_refund({
    order_id: orderId,
    amount_cents: item.unit_price_cents,
    reason: 'damaged',
    note: `Customer reports one item arrived broken. Refund of one unit of ${item.sku} (${item.name}).`,
  });
  return {
    action: 'refund_created',
    order_number: order.number,
    refund_id: res.refund.id,
    refund_status: res.refund.status,
    refund_reason: res.refund.reason,
    refunded_item: { sku: item.sku, name: item.name, units: 1 },
    amount_usd: res.refund.amount_cents / 100,
    refundable_usd: res.order_refundable_cents / 100,
  };
} catch (e) {
  return {
    action: 'none',
    reason: `The refund failed: ${e.message}`,
    order_number: order.number,
    order_status: order.status,
    attempted_item: { sku: item.sku, name: item.name, unit_price_usd: item.unit_price_cents / 100 },
    refundable_usd: order.refundable_cents / 100,
  };
}
