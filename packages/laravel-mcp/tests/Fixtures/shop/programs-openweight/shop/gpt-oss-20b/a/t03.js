const code = async () => {
  const allProducts = [];
  let cursor = undefined;
  do {
    const res = await tools.search_products({ active: true, limit: 50, cursor });
    allProducts.push(...res.data);
    cursor = res.next_cursor;
  } while (cursor);

  const productMap = new Map();
  allProducts.forEach(p => productMap.set(p.id, { sku: p.sku, name: p.name }));

  const inventoryResults = [];
  for (let i = 0; i < allProducts.length; i += 50) {
    const batchIds = allProducts.slice(i, i + 50).map(p => p.id);
    const inv = await tools.get_inventory({ product_ids: batchIds });
    inventoryResults.push(inv);
  }

  const stockMap = new Map(); // product_id -> { on_hand, reserved, reorder_point }
  for (const invResult of inventoryResults) {
    // invResult is unknown, but expected to be JSON
    const data = typeof invResult === 'string' ? JSON.parse(invResult) : invResult;
    // Assume inventory array is under a key 'inventory' or directly the array
    const invArray = data.inventory ?? data;
    for (const item of invArray) {
      const pid = item.product_id;
      if (!stockMap.has(pid)) {
        stockMap.set(pid, { on_hand: 0, reserved: 0, reorder_point: null });
      }
      const rec = stockMap.get(pid);
      rec.on_hand += item.on_hand ?? 0;
      rec.reserved += item.reserved ?? 0;
      // Use the first non-null reorder_point found
      if (rec.reorder_point === null && item.reorder_point != null) {
        rec.reorder_point = item.reorder_point;
      }
    }
  }

  const results = [];
  for (const [pid, stats] of stockMap.entries()) {
    const available = stats.on_hand - stats.reserved;
    if (stats.reorder_point != null && available < stats.reorder_point) {
      const shortfall = stats.reorder_point - available;
      const prod = productMap.get(pid);
      results.push({
        sku: prod.sku,
        name: prod.name,
        available_units: available,
        reorder_point: stats.reorder_point,
        shortfall,
      });
    }
  }

  results.sort((a, b) => b.shortfall - a.shortfall);
  return results;
};
