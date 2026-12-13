const order = await tools.get_order({ order_id: 1137 });
if (order.refunded_cents > 0) {
  console.log("Order already has a refund.");
} else {
  const items = await tools.list_order_items({ order_id: 1137 });
  const mostExpensive = items.reduce((max, item) => (item.line_total_cents > max.line_total_cents ? item : max));
  await tools.create_refund({
    order_id: 1137,
    amount_cents: mostExpensive.line_total_cents,
    reason: "damaged",
    note: "Item arrived broken"
  });
  const updatedOrder = await tools.get_order({ order_id: 1137 });
  console.log(`Refunded ${mostExpensive.quantity} unit(s) of product ${mostExpensive.sku}.`);
  console.log(`Refundable amount on order: ${updatedOrder.refundable_cents} cents.`);
}
