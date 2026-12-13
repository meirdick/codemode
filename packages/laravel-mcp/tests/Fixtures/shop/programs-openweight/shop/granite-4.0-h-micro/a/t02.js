const order = await tools.get_order({ order_id: 1137 });
if (order.refunded_cents > 0) {
  console.log("Order already has a refund.");
} else {
  const items = await tools.list_order_items({ order_id: 1137 });
  const maxProduct = items.reduce((max, item) => (item.line_total_cents > max.line_total_cents ? item : max));
  await tools.create_refund({
    order_id: 1137,
    amount_cents: maxProduct.line_total_cents,
    reason: "damaged",
    note: "Item arrived broken",
  });
  const refund = await tools.get_order({ order_id: 1137 });
  console.log(`Refundable amount: ${refund.refundable_cents} cents`);
}
