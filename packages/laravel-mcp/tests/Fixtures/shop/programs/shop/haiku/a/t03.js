const products = [];
let cursor = undefined;
do {
  const page = await tools.search_products({ active: true, limit: 50, cursor });
  products.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const ids = products.map((p) => p.id);
const chunks = [];
for (let i = 0; i < ids.length; i += 50) chunks.push(ids.slice(i, i + 50));

const stockResults = await Promise.all(
  chunks.map((chunk) => tools.get_inventory({ product_ids: chunk })),
);

const stock = {};
for (const res of stockResults) {
  const rows = Array.isArray(res) ? res : res.items ?? res.products ?? [];
  for (const row of rows) {
    const pid = row.product_id ?? row.id;
    stock[pid] ??= { available: 0, reorderPoint: 0 };
    stock[pid].available += (row.on_hand ?? 0) - (row.reserved ?? 0);
    stock[pid].reorderPoint = Math.max(stock[pid].reorderPoint, row.reorder_point ?? 0);
  }
}

const low = [];
for (const p of products) {
  const s = stock[p.id];
  if (!s) continue;
  if (s.available < s.reorderPoint) {
    low.push({
      sku: p.sku,
      name: p.name,
      available: s.available,
      reorder_point: s.reorderPoint,
      shortfall: s.reorderPoint - s.available,
    });
  }
}

low.sort((a, b) => b.shortfall - a.shortfall);
return low;
