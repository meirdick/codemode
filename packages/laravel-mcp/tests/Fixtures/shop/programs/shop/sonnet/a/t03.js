const products = [];
let cursor;
do {
  const r = await tools.search_products({ active: true, limit: 50, cursor });
  products.push(...r.data);
  cursor = r.next_cursor;
} while (cursor);
const chunks = [];
for (let i = 0; i < products.length; i += 50) chunks.push(products.slice(i, i + 50).map((p) => p.id));
const results = await Promise.all(chunks.map((ids) => tools.get_inventory({ product_ids: ids })));
const byId = new Map(products.map((p) => [p.id, p]));
const out = [];
for (const r of results) {
  const list = Array.isArray(r) ? r : r.items || r.inventory || r.products || r.data || [];
  for (const inv of list) {
    const pid = inv.product_id ?? inv.id;
    const p = byId.get(pid);
    if (!p) continue;
    const whs = inv.warehouses || inv.stock || [];
    const onHand = whs.reduce((s, w) => s + (w.on_hand ?? 0), 0);
    const reserved = whs.reduce((s, w) => s + (w.reserved ?? 0), 0);
    const available = onHand - reserved;
    const reorder = inv.reorder_point ?? whs.reduce((s, w) => s + (w.reorder_point ?? 0), 0);
    if (available < reorder) {
      out.push({ sku: p.sku, name: p.name, available, reorder_point: reorder, shortfall: reorder - available });
    }
  }
}
out.sort((a, b) => b.shortfall - a.shortfall);
return out;
