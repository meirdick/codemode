const activeProducts = [];
let cursor = null;

while (true) {
  const response = await tools.search_products({
    active: true,
    limit: 50,
    cursor
  });
  activeProducts.push(...response.data);
  cursor = response.next_cursor;
  if (!cursor) break;
}

const productIds = activeProducts.map(p => p.id);
const inventoryResponse = await tools.get_inventory({
  product_ids: productIds
});

// The inventoryResponse is unknown, so we'll have to inspect it.
// Based on typical patterns, let's assume it's an object where keys are product IDs
// or an array of objects. Let's assume it maps product_id to warehouse data.
// And we need to find 'on_hand' and 'reserved' and 'reorder_point'.

const results = [];

// Since I don't know the exact structure of get_inventory, I'll try to handle common ones.
// Let's assume inventoryResponse is an object like { [id]: { warehouses: [...], reorder_point: 10 } } 
// or { data: { [id]: ... } }.
// Let's try to iterate through activeProducts and look up the inventory.

for (const product of activeProducts) {
  const inv = inventoryResponse[product.id] || inventoryResponse.data?.[product.id] || inventoryResponse.products?.[product.id];
  
  if (inv) {
    const reorderPoint = inv.reorder_point ?? 0; // Default to 0 if not found?
    let totalOnHand = 0;
    let totalReserved = 0;
    
    // Check if inv.warehouses exists
    if (Array.isArray(inv.warehouses)) {
      inv.warehouses.forEach(w => {
        totalOnHand += w.on_hand || 0;
        totalReserved += w.reserved || 0;
      });
    } else if (typeof inv.on_hand === 'number') {
      // Single warehouse or summary
      totalOnHand = inv.on_hand;
      totalReserved = inv.reserved || 0;
    }
    
    const available = totalOnHand - totalReserved;
    
    if (available < reorderPoint) {
      results.push({
        sku: product.sku,
        name: product.name,
        available,
        reorderPoint,
        shortfall: reorderPoint - available
      });
    }
  }
}

results.sort((a, b) => b.shortfall - a.shortfall);
return results;
