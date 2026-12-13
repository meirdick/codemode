const start_date = "2026-11-01";
const end_date = "2026-11-30";

let all_refunds = [];
let cursor = null;

// 1. Fetch all refunds in November 2026
while (true) {
  const response = await tools.list_refunds({
    created_from: start_date,
    created_to: end_date,
    cursor: cursor,
    limit: 50
  });
  all_refunds.push(...response.data);
  cursor = response.next_cursor;
  if (!cursor) break;
}

// 2. Approved refunds report: count and total per reason
const approved_refunds_by_reason = {};
const order_ids_with_any_refund = new Set();

for (const refund of all_refunds) {
  order_ids_with_any_refund.add(refund.order_id);
  if (refund.status === "approved") {
    if (!approved_refunds_by_reason[refund.reason]) {
      approved_refunds_by_reason[refund.reason] = { count: 0, total_cents: 0 };
    }
    approved_refunds_by_reason[refund.reason].count += 1;
    approved_refunds_by_reason[refund.reason].total_cents += refund.amount_cents;
  }
}

// Format the approved refunds report
const refund_report_per_reason = Object.entries(approved_refunds_by_reason).map(([reason, stats]) => ({
  reason,
  count: stats.count,
  total_dollars: stats.total_cents / 100
}));

// 3. Find the three products that appear most often in those orders
const product_counts = {}; // product_id -> { name, count }

const order_ids_array = Array.from(order_ids_with_any_refund);
// To stay within limits, use Promise.all for fetching items
// We'll fetch items in chunks of 10 to avoid hitting 50 calls too fast
const chunks = [];
for (let i = 0; i < order_ids_array.length; i += 10) {
  chunks.push(order_ids_array.slice(i, i + 10));
}

for (const chunk of chunks) {
  const items_results = await Promise.all(
    chunk.map(order_id => tools.list_order_items({ order_id }).catch(err => {
      console.error(`Error fetching items for order ${order_id}: ${err.message}`);
      return { items: [] };
    }))
  );

  for (const res of items_results) {
    for (const item of res.items) {
      if (!product_counts[item.product_id]) {
        product_counts[item.product_id] = { name: item.name, count: 0 };
      }
      product_counts[item.product_id].count += item.quantity;
    }
  }
}

const top_products = Object.entries(product_counts)
  .map(([id, info]) => ({
    product_id: parseInt(id),
    name: info.name,
    count: info.count
  }))
  .sort((a, b) => b.count - a.count)
  .slice(0, 3);

return {
  approved_refunds_report: refund_report_per_reason,
  top_products_in_refunded_orders: top_products
};
