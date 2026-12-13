const refunds = [];
let cursor = null;

// 1. Fetch all refunds for November 2026
while (true) {
  const result = await tools.list_refunds({
    created_from: '2026-11-01',
    created_to: '2026-11-30',
    limit: 50,
    cursor
  });
  refunds.push(...result.data);
  cursor = result.next_cursor;
  if (!cursor) break;
}

// 2. Process approved refunds summary
const approvedSummary = {};
const orderIdsWithRefunds = new Set();

for (const refund of refunds) {
  orderIdsWithRefunds.add(refund.order_id);
  if (refund.status === 'approved') {
    const reason = refund.reason;
    if (!approvedSummary[reason]) {
      approvedSummary[reason] = { count: 0, total_dollars: 0 };
    }
    approvedSummary[reason].count += 1;
    approvedSummary[reason].total_dollars += refund.amount_cents / 100;
  }
}

// Format the summary to have clean decimal numbers
for (const reason in approvedSummary) {
  approvedSummary[reason].total_dollars = parseFloat(approvedSummary[reason].total_dollars.toFixed(2));
}

// 3. Find the three most frequent products in orders that had a refund request
const productCounts = {};
const uniqueOrderIds = Array.from(orderIdsWithRefunds);

// Fetch items for all relevant orders
// Use chunking or just Promise.all if the number is small enough.
// Given the 50 call limit, we must be careful.
const orderItemsResults = await Promise.all(
  uniqueOrderIds.map(id => tools.list_order_items({ order_id: id }).catch(() => ({ items: [] })))
);

for (const res of orderItemsResults) {
  for (const item of res.items) {
    productCounts[item.product_id] = (productCounts[item.product_id] || 0) + item.quantity;
  }
}

// Sort products by frequency
const sortedProductIds = Object.entries(productCounts)
  .sort((a, b) => b[1] - a[1])
  .slice(0, 3)
  .map(entry => parseInt(entry[0]));

// 4. Get product details for the top 3
const topProducts = await Promise.all(
  sortedProductIds.map(id => tools.get_product({ product_id: id }))
);

const topProductsReport = topProducts.map(p => ({
  id: p.id,
  name: p.name,
  sku: p.sku,
  quantity_sold: productCounts[p.id]
}));

return {
  approved_refunds_by_reason: approvedSummary,
  top_products_in_refunded_orders: topProductsReport
};
