function parse(r) {
  if (typeof r === "string") {
    try { return JSON.parse(r); } catch (e) { return r; }
  }
  return r;
}
const products = [];
let cursor;
do {
  const page = await tools.search_products({ active: true, cursor, limit: 50 });
  products.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const chunks = [];
for (let i = 0; i < products.length; i += 50) chunks.push(products.slice(i, i + 50).map((p) => p.id));
const results = await Promise.all(chunks.map((ids) => tools.get_inventory({ product_ids: ids })));

const byId = {};
for (const p of products) byId[p.id] = p;
const low = [];
for (const raw of results) {
  const r = parse(raw);
  const rows = Array.isArray(r) ? r : r.items || r.inventory || r.products || r.data || [];
  for (const row of rows) {
    const pid = row.product_id ?? row.id;
    const whs = row.warehouses || row.stock || row.levels || [];
    const list = Array.isArray(whs) ? whs : Object.values(whs);
    let onHand = 0, reserved = 0;
    if (list.length) {
      for (const w of list) {
        onHand += w.on_hand ?? w.onHand ?? w.quantity ?? 0;
        reserved += w.reserved ?? 0;
      }
    } else {
      onHand = row.on_hand ?? 0;
      reserved = row.reserved ?? 0;
    }
    const reorder = row.reorder_point ?? row.reorderPoint ?? (list[0] && (list[0].reorder_point ?? list[0].reorderPoint));
    const available = onHand - reserved;
    if (reorder != null && available < reorder) {
      const p = byId[pid] || {};
      low.push({ sku: p.sku || row.sku, name: p.name || row.name, available, reorder_point: reorder, shortfall: reorder - available });
    }
  }
}
low.sort((a, b) => b.shortfall - a.shortfall);
return low;
