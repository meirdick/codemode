const code = async () => {
  const refundsByReason = {};
  const orderIds = new Set();

  // Fetch all approved refunds in November 2026
  let cursor = null;
  do {
    const { data, next_cursor } = await tools.list_refunds({
      created_from: "2026-11-01",
      created_to: "2026-11-30",
      status: "approved",
      limit: 50,
      cursor,
    });
    data.forEach((r) => {
      const { reason, amount_cents, order_id } = r;
      refundsByReason[reason] = (refundsByReason[reason] || { count: 0, total_cents: 0 });
      refundsByReason[reason].count += 1;
      refundsByReason[reason].total_cents += amount_cents;
      orderIds.add(order_id);
    });
    cursor = next_cursor;
  } while (cursor);

  // Convert to array with dollars
  const refundsByReasonArr = Object.entries(refundsByReason).map(
    ([reason, { count, total_cents }]) => ({
      reason,
      count,
      total_dollars: Number((total_cents / 100).toFixed(2)),
    })
  );

  // Fetch order items for each order that had a refund
  const orderItemPromises = Array.from(orderIds).map((order_id) =>
    tools.list_order_items({ order_id })
  );
  const orderItemsList = await Promise.all(orderItemPromises);

  // Count product occurrences
  const productCount = {};
  orderItemsList.forEach(({ items }) => {
    items.forEach((item) => {
      const pid = item.product_id;
      productCount[pid] = (productCount[pid] || 0) + 1;
    });
  });

  // Get top 3 products
  const topProductIds = Object.entries(productCount)
    .sort((a, b) => b[1] - a[1])
    .slice(0, 3)
    .map(([pid]) => Number(pid));

  const productDetailsPromises = topProductIds.map((pid) =>
    tools.get_product({ product_id: pid })
  );
  const productDetails = await Promise.all(productDetailsPromises);

  const topProducts = productDetails.map((p, idx) => ({
    product_id: p.id,
    sku: p.sku,
    name: p.name,
    count: productCount[p.id],
  }));

  return {
    refunds_by_reason: refundsByReasonArr,
    top_products: topProducts,
  };
};
return code();
