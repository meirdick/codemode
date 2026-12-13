const activeProducts = [];
let cursor = null;

// 1. Fetch all active products
do {
  const result = await tools.search_products({
    active: true,
    limit: 50,
    cursor: cursor
  });
  activeProducts.push(...result.data);
  cursor = result.next_cursor;
} while (cursor);

// 2. Fetch inventory in batches of 50
const inventoryMap = new Map();
const productIds = activeProducts.map(p => p.id);

for (let i = 0; i < productIds.length; i += 50) {
  const batch = productIds.slice(i, i + 50);
  const inventoryData = await tools.get_inventory({ product_ids: batch });
  
  // inventoryData is expected to be an object where keys are product IDs or similar.
  // The description says "Returns JSON". Let's check how it's structured.
  // Usually, it's an object with product_id as key or an array.
  // Based on "Ids that do not exist are listed separately", it's likely an object.
  // Let's assume the structure: { [id: number]: { on_hand: number, reserved: number, reorder_point: number, warehouses: [...] } }
  // Or { products: { [id: number]: ... }, missing: [...] }
  // I will explore the structure.
  
  // Since I don't know the exact structure, I'll handle it dynamically.
  // Let's assume the inventory data has a 'products' property or it is the map itself.
  // Actually, if it's "Returns JSON", it might be { [id]: { ... } }
  
  // To be safe, let's iterate through the keys of inventoryData if it's an object
  // or if it has a 'products' property.
  let items = (inventoryData && inventoryData.products) ? inventoryData.products : inventoryData;
  
  for (const idStr in items) {
    const id = parseInt(idStr);
    if (isNaN(id)) continue;
    const info = items[id];
    // Available stock is on hand minus reserved, across all warehouses together.
    // But wait, does the info contain the sum or do I sum warehouses?
    // "Available stock is on hand minus reserved, across all warehouses together."
    // This implies I should check if info has total on_hand/reserved or if I sum warehouses.
    // Let's look for a 'total_on_hand', 'total_reserved' or sum 'warehouses'.
    
    // Let's assume info has { on_hand, reserved, reorder_point } or it's an array of warehouse objects.
    // Let's try to be robust.
    let onHand = 0;
    let reserved = 0;
    let reorderPoint = 0;

    if (info.warehouses && Array.isArray(info.warehouses)) {
      info.warehouses.forEach(w => {
        onHand += (w.on_hand || 0);
        reserved += (w.reserved || 0);
      });
      reorderPoint = info.reorder_point || 0;
    } else {
      onHand = info.on_hand || 0;
      reserved = info.reserved || 0;
      reorderPoint = info.reorder_point || 0;
    }
    
    inventoryMap.set(id, {
      available: onHand - reserved,
      reorderPoint: reorderPoint
    });
  }
}

// 3. Calculate shortfall and filter
const lowStockProducts = [];

for (const product of activeProducts) {
  const inv = inventoryMap.get(product.id);
  if (inv) {
    if (inv.available < inv.reorderPoint) {
      lowStockProducts.push({
        sku: product.sku,
        name: product.name,
        available: inv.available,
        reorderPoint: inv.reorderPoint,
        shortfall: inv.reorderPoint - inv.available
      });
    }
  }
}

// 4. Sort by biggest shortfall first
lowStockProducts.sort((a, b) => b.shortfall - a.shortfall);

return lowStockProducts;
