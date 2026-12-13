const products = [];
let cursor;
do {
  const page = await tools.search_products({ active: true, limit: 50, ...(cursor ? { cursor } : {}) });
  products.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const chunks = [];
for (let i = 0; i < products.length; i += 50) chunks.push(products.slice(i, i + 50).map((p) => p.id));

const results = await Promise.all(chunks.map((ids) => tools.get_inventory({ product_ids: ids })));

function pick(obj, names) {
  for (const n of names) {
    if (obj && typeof obj[n] === 'number') return obj[n];
  }
  return undefined;
}
const ON_HAND = ['on_hand', 'onHand', 'quantity_on_hand', 'in_stock', 'stock', 'quantity', 'qty'];
const RESERVED = ['reserved', 'quantity_reserved', 'reserved_units', 'allocated'];
const AVAILABLE = ['available', 'available_units'];
const REORDER = ['reorder_point', 'reorderPoint', 'reorder_level', 'reorder_at'];

function rowsOf(res) {
  const inv = typeof res === 'string' ? JSON.parse(res) : res;
  if (Array.isArray(inv)) return inv;
  const list = inv.products || inv.data || inv.items || inv.inventory || inv.results || inv.stock;
  if (Array.isArray(list)) return list;
  if (list && typeof list === 'object') {
    return Object.keys(list).map((k) => {
      const v = list[k];
      return Array.isArray(v) ? { product_id: Number(k), warehouses: v } : { product_id: Number(k), ...v };
    });
  }
  return [];
}

const stock = {};
for (const res of results) {
  for (const row of rowsOf(res)) {
    const pid = row.product_id !== undefined ? row.product_id : row.id;
    const s = stock[pid] || (stock[pid] = { available: 0, productReorder: undefined, warehouseReorder: 0, hasWarehouseReorder: false });
    const levels = row.warehouses || row.levels || row.locations || row.stock_levels || (Array.isArray(row.stock) ? row.stock : null);
    const productReorder = pick(row, REORDER);
    if (Array.isArray(levels)) {
      if (productReorder !== undefined) s.productReorder = productReorder;
    }
    for (const lv of Array.isArray(levels) ? levels : [row]) {
      const onHand = pick(lv, ON_HAND);
      const reserved = pick(lv, RESERVED) || 0;
      const available = onHand !== undefined ? onHand - reserved : pick(lv, AVAILABLE) || 0;
      s.available += available;
      const r = pick(lv, REORDER);
      if (r !== undefined) {
        s.warehouseReorder += r;
        s.hasWarehouseReorder = true;
      }
    }
  }
}

const low = [];
const noData = [];
for (const p of products) {
  const s = stock[p.id];
  if (!s) {
    noData.push(p.sku);
    continue;
  }
  const reorderPoint = s.productReorder !== undefined ? s.productReorder : s.hasWarehouseReorder ? s.warehouseReorder : null;
  if (reorderPoint === null) {
    noData.push(p.sku);
    continue;
  }
  if (s.available < reorderPoint) {
    low.push({
      sku: p.sku,
      name: p.name,
      available: s.available,
      reorder_point: reorderPoint,
      shortfall: reorderPoint - s.available,
    });
  }
}
low.sort((a, b) => b.shortfall - a.shortfall || (a.sku < b.sku ? -1 : 1));

if (noData.length) console.warn(`no stock data for ${noData.length} products: ${noData.slice(0, 20).join(', ')}`);

return { active_products_checked: products.length, low_stock_count: low.length, low_stock: low };
