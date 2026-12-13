const products = [];
let cursor;
do {
  const page = await tools.search_products({ active: true, limit: 50, cursor });
  products.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const chunks = [];
for (let i = 0; i < products.length; i += 50) chunks.push(products.slice(i, i + 50).map((p) => p.id));
const results = await Promise.all(chunks.map((ids) => tools.get_inventory({ product_ids: ids })));

const num = (v) => (typeof v === "number" ? v : Number(v) || 0);
const stock = {};
for (const r0 of results) {
  const r = typeof r0 === "string" ? JSON.parse(r0) : r0;
  const list = Array.isArray(r) ? r : r.items || r.products || r.inventory || r.data || [];
  for (const entry of list) {
    const pid = entry.product_id != null ? entry.product_id : entry.id;
    const s = stock[pid] || (stock[pid] = { available: 0, reorder_point: null });
    const whs = entry.warehouses || entry.levels || entry.stock || [entry];
    for (const w of whs) {
      const onHand = num(w.on_hand != null ? w.on_hand : w.onHand);
      const reserved = num(w.reserved);
      s.available += onHand - reserved;
      const rp = w.reorder_point != null ? w.reorder_point : w.reorderPoint;
      if (rp != null && whs !== undefined && entry.reorder_point == null) s.reorder_point = (s.reorder_point || 0) + num(rp);
    }
    if (entry.reorder_point != null) s.reorder_point = num(entry.reorder_point);
  }
}

const low = [];
for (const p of products) {
  const s = stock[p.id];
  if (!s || s.reorder_point == null) continue;
  if (s.available < s.reorder_point) {
    low.push({ sku: p.sku, name: p.name, available: s.available, reorder_point: s.reorder_point, shortfall: s.reorder_point - s.available });
  }
}
low.sort((a, b) => b.shortfall - a.shortfall || a.sku.localeCompare(b.sku));
return low;
