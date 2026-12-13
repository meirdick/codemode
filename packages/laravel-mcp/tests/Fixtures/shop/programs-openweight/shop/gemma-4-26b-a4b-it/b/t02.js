const order_id = 1137;
const order = await tools.get_order({ order_id });
const items_resp = await tools.list_order_items({ order_id });
const refunds_resp = await tools.list_refunds({ order_id });

let result = "";
let refundable_cents = order.refundable_cents;

if (refunds_resp.data.length > 0) {
  result = "The order already has a refund, so no action was taken.";
} else {
  const items = items_resp.items;
  if (items.length === 0) {
    result = "The order has no items, so I couldn't find a product to refund.";
  } else {
    let most_expensive_item = items[0];
    for (const item of items) {
      if (item.unit_price_cents > most_expensive_item.unit_price_cents) {
        most_expensive_item = item;
      }
    }

    const refund_amount = most_expensive_item.unit_price_cents;
    const refund_res = await tools.create_refund({
      order_id: order_id,
      amount_cents: refund_amount,
      reason: "damaged",
      note: "One unit arrived broken per customer request."
    });

    refundable_cents = refund_res.order_refundable_cents;
    result = `Refunded one unit of ${most_expensive_item.name} ($${(refund_amount / 100).toFixed(2)}) because it arrived broken.`;
  }
}

return {
  action_taken: result,
  remaining_refundable: `$${(refundable_cents / 100).toFixed(2)}`
};
