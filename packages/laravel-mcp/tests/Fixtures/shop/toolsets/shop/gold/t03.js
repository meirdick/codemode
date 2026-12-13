// Active products whose available stock (on hand - reserved, all warehouses) is below the reorder point.
const products = [];
let cursor;
do {
  const page = await tools.search_products({ active: true, limit: 50, cursor });
  products.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const stock = [];
for (let i = 0; i < products.length; i += 50) {
  const ids = products.slice(i, i + 50).map((p) => p.id);
  const report = await tools.get_inventory({ product_ids: ids });
  stock.push(...report.products);
}
const byId = new Map(products.map((p) => [p.id, p]));

const low = [];
for (const s of stock) {
  const available = Object.values(s.warehouses).reduce((n, w) => n + w.on_hand - w.reserved, 0);
  if (available < s.reorder_point) {
    const p = byId.get(s.product_id);
    low.push({ sku: p.sku, name: p.name, available, reorder_point: s.reorder_point, shortfall: s.reorder_point - available });
  }
}
low.sort((a, b) => b.shortfall - a.shortfall || a.sku.localeCompare(b.sku));
return low;
