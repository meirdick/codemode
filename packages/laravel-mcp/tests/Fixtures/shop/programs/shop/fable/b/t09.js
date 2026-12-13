const CUTOFF = '2026-08-31'; // an order after this day means the customer is still active

const customers = [];
let p = 1;
let last = 1;
do {
  const res = await tools.search_customers({ country: 'DE', page: p, per_page: 50 });
  customers.push(...res.data);
  last = res.meta.last_page;
  p += 1;
} while (p <= last);

const callsUsed = p - 1;
const lastOrder = {}; // customer_id -> placed_at of the newest order

if (customers.length + callsUsed <= 48) {
  // Orders come newest first, so one record per customer is enough.
  const pages = await Promise.all(customers.map((c) => tools.list_orders({ customer_id: c.id, limit: 1 })));
  customers.forEach((c, i) => {
    if (pages[i].data[0]) lastOrder[c.id] = pages[i].data[0].placed_at;
  });
} else {
  // Too many customers for one call each: read all orders, newest first.
  console.log(`${customers.length} customers; reading all orders instead`);
  const wanted = {};
  for (const c of customers) wanted[c.id] = true;
  let cursor;
  do {
    const page = await tools.list_orders({ limit: 50, ...(cursor ? { cursor } : {}) });
    for (const o of page.data) {
      if (wanted[o.customer_id] && !lastOrder[o.customer_id]) lastOrder[o.customer_id] = o.placed_at;
    }
    cursor = page.next_cursor;
  } while (cursor);
}

const inactive = [];
for (const c of customers) {
  const placedAt = lastOrder[c.id];
  if (!placedAt) {
    inactive.push({ name: c.name, email: c.email, last_order_date: null, note: 'never ordered' });
  } else if (placedAt.slice(0, 10) <= CUTOFF) {
    inactive.push({ name: c.name, email: c.email, last_order_date: placedAt.slice(0, 10) });
  }
}

inactive.sort((a, b) => {
  if (a.last_order_date === b.last_order_date) return a.name < b.name ? -1 : 1;
  if (a.last_order_date === null) return -1;
  if (b.last_order_date === null) return 1;
  return a.last_order_date < b.last_order_date ? -1 : 1;
});

return { german_customers: customers.length, inactive_count: inactive.length, inactive };
