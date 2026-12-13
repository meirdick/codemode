const orderId = 1137;
const order = await tools.get_order({order_id: orderId});
if (order.refunded_cents > 0) {
  return {
    status: 'already refunded',
    refunded_cents: order.refunded_cents,
    remaining_refundable_cents: order.refundable_cents
  };
}
const itemsResp = await tools.list_order_items({order_id: orderId});
const items = itemsResp.items;
if (!items || items.length === 0) {
  return {status: 'no items'};
}
const maxItem = items.reduce((a,b)=> a.unit_price_cents > b.unit_price_cents ? a : b);
const amount = maxItem.unit_price_cents;
const refundResp = await tools.create_refund({
  order_id: orderId,
  amount_cents: amount,
  reason: 'damaged'
});
const updated = await tools.get_order({order_id: orderId});
return {
  status: 'refund created',
  refund_id: refundResp.refund.id,
  amount_cents: amount,
  remaining_refundable_cents: updated.refundable_cents
};
