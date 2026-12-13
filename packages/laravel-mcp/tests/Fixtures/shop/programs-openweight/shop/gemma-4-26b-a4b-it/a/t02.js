const orderId = 1137;
const order = await tools.get_order({ order_id: orderId });
const refunds = await tools.list_refunds({ order_id: orderId });

let statusMessage = "";
let remainingRefundable = order.refundable_cents;

if (refunds.data.length > 0) {
  statusMessage = "The order already has a refund.";
} else {
  const itemsResponse = await tools.list_order_items({ order_id: orderId });
  const items = itemsResponse.items;
  
  if (items.length === 0) {
    statusMessage = "No items found on the order.";
  } else {
    // Find the most expensive product by unit price
    const expensiveItem = items.reduce((prev, current) => {
      return (prev.unit_price_cents > current.unit_price_cents) ? prev : current;
    });

    try {
      const refundResult = await tools.create_refund({
        order_id: orderId,
        amount_cents: expensiveItem.unit_price_cents,
        reason: "damaged",
        note: `Refund for one unit of ${expensiveItem.name}`
      });
      statusMessage = `Refunded one unit of ${expensiveItem.name} ($${(expensiveItem.unit_price_cents / 100).toFixed(2)}) due to damage.`;
      remainingRefundable = refundResult.order_refundable_cents;
    } catch (error) {
      statusMessage = `Failed to create refund: ${error.message}`;
    }
  }
}

return {
  action_taken: statusMessage,
  refundable_cents_remaining: remainingRefundable
};
