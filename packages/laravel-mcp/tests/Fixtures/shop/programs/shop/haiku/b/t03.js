const products = [];
let page = 1;
let last = 1;
do {
  const res = await tools.search_products({ active: true, limit: 50, cursor: undefined });
  products.push(...res.data);
  last = res.next_cursor;
  page += 1;
} while (false);

let cursor = last;
while (cursor) {
  const res = await tools.search_products({ active: true, limit: 50, cursor });
  products.push(...res.data);
  cursor = res.next_cursor;
}

const ids = products.map((p) => p.id);
const chunks = [];
for (let i = 0; i < ids.length; i += 50) {
  chunks.push(ids.slice(i, i + 50));
}

const inventories = await Promise.all(chunks.map((c) => tools.get_inventory({ product_ids: c })));
console.log(`loaded ${products.length} products in ${chunks.length} inventory batches`);

const low = [];
for (const inv of inventories) {
  console.log(typeof inv);
}

return { products: products.length, inventories };
