const products = [];
let cursor;
do {
  const page = await tools.search_products({ active: true, limit: 50, ...(cursor ? { cursor } : {}) });
  products.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const batches = [];
for (let i = 0; i < products.length; i += 50) batches.push(products.slice(i, i + 50).map((p) => p.id));
const reports = await Promise.all(batches.map((product_ids) => tools.get_inventory({ product_ids })));

const first = (obj, keys) => {
  for (const key of keys) if (obj && obj[key] != null) return obj[key];
  return undefined;
};
const num = (v) => (v == null ? 0 : Number(v) || 0);

// The inventory result has no declared shape: accept a list of products with
// nested warehouses, or flat rows of one product and one warehouse.
const stock = new Map();
const add = (pid, onHand, reserved, reorder, reorderIsTotal) => {
  const entry = stock.get(pid) ?? { on_hand: 0, reserved: 0, reorder_sum: 0, reorder_total: null };
  entry.on_hand += num(onHand);
  entry.reserved += num(reserved);
  if (reorder != null) {
    if (reorderIsTotal) entry.reorder_total = num(reorder);
    else entry.reorder_sum += num(reorder);
  }
  stock.set(pid, entry);
};
const ON_HAND = ['on_hand', 'onHand', 'quantity_on_hand', 'quantity', 'stock'];
const RESERVED = ['reserved', 'quantity_reserved', 'allocated'];
const REORDER = ['reorder_point', 'reorderPoint', 'reorder_level'];

for (let report of reports) {
  if (typeof report === 'string') report = JSON.parse(report);
  let rows = Array.isArray(report) ? report : first(report, ['products', 'data', 'items', 'inventory', 'levels', 'results']);
  if (rows && !Array.isArray(rows)) rows = Object.entries(rows).map(([id, v]) => ({ product_id: Number(id), ...v }));
  if (!rows) throw new Error('Unexpected inventory shape: ' + JSON.stringify(report).slice(0, 400));

  for (const row of rows) {
    const pid = first(row, ['product_id', 'productId', 'id']);
    let warehouses = first(row, ['warehouses', 'levels', 'stock_levels', 'locations', 'by_warehouse']);
    if (warehouses && !Array.isArray(warehouses)) warehouses = Object.values(warehouses);
    if (Array.isArray(warehouses)) {
      const productReorder = first(row, REORDER);
      if (productReorder != null) add(pid, 0, 0, productReorder, true);
      else if (!stock.has(pid)) add(pid, 0, 0, null, false);
      for (const wh of warehouses) add(pid, first(wh, ON_HAND), first(wh, RESERVED), productReorder != null ? null : first(wh, REORDER), false);
    } else {
      add(pid, first(row, ON_HAND), first(row, RESERVED), first(row, REORDER), false);
    }
  }
}

const low = [];
for (const product of products) {
  const entry = stock.get(product.id);
  if (!entry) continue;
  const available = entry.on_hand - entry.reserved;
  const reorderPoint = entry.reorder_total ?? entry.reorder_sum;
  if (available < reorderPoint) {
    low.push({
      sku: product.sku,
      name: product.name,
      available,
      reorder_point: reorderPoint,
      shortfall: reorderPoint - available,
    });
  }
}
low.sort((a, b) => b.shortfall - a.shortfall || a.sku.localeCompare(b.sku));

console.log(`checked ${products.length} active products, ${stock.size} with stock data`);
return { count: low.length, products: low };
