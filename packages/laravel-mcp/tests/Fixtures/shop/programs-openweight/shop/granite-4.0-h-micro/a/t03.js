const products = await tools.search_products({ active: true });
const inventory = await tools.get_inventory({ product_ids: products.map((p) => p.id) });

const results = [];
for (const p of products) {
  const inv = inventory.find((i) => i.product_id === p.id);
  if (!inv) continue;
  const available = inv.subtotal_cents / 100;
  const reorderPoint = p.price_cents * 10; // example reorder point
  if (available < reorderPoint) {
    results.push({
      sku: p.sku,
      name: p.name,
      available: available,
      reorderPoint: reorderPoint,
      shortfall: reorderPoint - available,
    });
  }
}

results.sort((a, b) => b.shortfall - a.shortfall);
return results;
