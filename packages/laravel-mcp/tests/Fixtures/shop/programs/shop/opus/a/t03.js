const products = [];
let cursor;
do {
  const page = await tools.search_products({ active: true, limit: 50, cursor });
  products.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const batches = [];
for (let i = 0; i < products.length; i += 50) batches.push(products.slice(i, i + 50).map((p) => p.id));
const results = await Promise.all(batches.map((ids) => tools.get_inventory({ product_ids: ids })));

const num = (o, keys) => {
  for (const k of keys) if (o && typeof o[k] === "number") return o[k];
  return null;
};
const entriesOf = (r) => {
  if (typeof r === "string") r = JSON.parse(r);
  if (Array.isArray(r)) return r;
  for (const k of ["inventory", "items", "products", "data", "stock", "results"]) if (Array.isArray(r?.[k])) return r[k];
  return [];
};

const byId = new Map(products.map((p) => [p.id, p]));
const low = [];
let logged = false;
for (const r of results) {
  for (const e of entriesOf(r)) {
    if (!logged) { console.log("sample entry keys:", Object.keys(e).join(",")); logged = true; }
    const pid = num(e, ["product_id", "id"]);
    const whs = e.warehouses ?? e.locations ?? e.stock ?? [];
    let available = 0;
    let whReorder = 0;
    let haveWhReorder = false;
    for (const w of whs) {
      available += (num(w, ["on_hand", "on_hand_units", "quantity_on_hand"]) ?? 0) - (num(w, ["reserved", "reserved_units"]) ?? 0);
      const rp = num(w, ["reorder_point", "reorder_level"]);
      if (rp != null) { whReorder += rp; haveWhReorder = true; }
    }
    if (whs.length === 0) available = (num(e, ["on_hand"]) ?? 0) - (num(e, ["reserved"]) ?? 0);
    const reorder = num(e, ["reorder_point", "reorder_level"]) ?? (haveWhReorder ? whReorder : null);
    if (reorder == null) continue;
    if (available < reorder) {
      const p = byId.get(pid);
      low.push({ sku: p?.sku ?? e.sku, name: p?.name ?? e.name, available, reorder_point: reorder, shortfall: reorder - available });
    }
  }
}
low.sort((a, b) => b.shortfall - a.shortfall);
return low;
