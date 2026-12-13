const results = await tools.search_products({ active: true });
const products = results.data;

const reorderPoints = {
  apparel: 100,
  home: 200,
  kitchen: 150,
  outdoor: 80,
  electronics: 500,
  toys: 300
};

const lowStockProducts = [];

for (const product of products) {
  const inventory = await tools.get_inventory({ product_ids: [product.id] });
  const onHand = inventory.data.reduce((sum, item) => sum + item, 0);
  const shortfall = reorderPoints[product.category] - onHand;
  if (shortfall > 0) {
    lowStockProducts.push({
      sku: product.sku,
      name: product.name,
      available_units: onHand,
      reorder_point: reorderPoints[product.category],
      shortfall
    });
  }
}

lowStockProducts.sort((a, b) => b.shortfall - a.shortfall);

return lowStockProducts;
