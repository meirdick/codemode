const customers = [];
let cursor = 1;
let more = true;
while (more) {
  const res = await tools.search_customers({ country: "DE", page: cursor, per_page: 50 });
  customers.push(...res.data);
  more = cursor < res.meta.last_page;
  cursor += 1;
}

const orders = await Promise.all(
  customers.map(async (c) => {
    const list = [];
    let next = undefined;
    do {
      const page = await tools.list_orders({ customer_id: c.id, placed_from: "2026-08-31", cursor: next, limit: 50 });
      list.push(...page.data);
      next = page.next_cursor;
    } while (next);
    return list;
  })
);

const inactive = [];
for (let i = 0; i < customers.length; i++) {
  const c = customers[i];
  const list = orders[i].filter((o) => o.status !== "cancelled");
  if (list.length === 0) {
    inactive.push({ name: c.name, email: c.email, last_order: "never ordered" });
    continue;
  }
  const last = list.reduce((a, b) => (a.placed_at > b.placed_at ? a : b));
  console.log(c.id);
}

return inactive;
