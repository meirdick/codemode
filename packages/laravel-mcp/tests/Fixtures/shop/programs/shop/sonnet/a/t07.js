const code = "FALL25";
const coupons = [];
for (let page = 1, last = 1; page <= last; page++) {
  const r = await tools.list_coupons({ page, per_page: 50 });
  coupons.push(...r.data);
  last = r.meta.last_page;
}
const c = coupons.find((x) => x.code.toUpperCase() === code);
if (!c) return { error: "coupon not found" };
const orders = [];
let cursor;
do {
  const r = await tools.list_orders({ placed_from: c.starts_at, placed_to: c.expires_at || undefined, limit: 50, cursor });
  orders.push(...r.data);
  cursor = r.next_cursor;
} while (cursor);
const valid = orders.filter((o) => o.status !== "cancelled");
const used = valid.filter((o) => (o.coupon_code || "").toUpperCase() === code);
const notUsed = valid.filter((o) => (o.coupon_code || "").toUpperCase() !== code);
const avg = (a) => (a.length ? Math.round(a.reduce((s, o) => s + o.total_cents, 0) / a.length) / 100 : null);
return {
  window: { from: c.starts_at, to: c.expires_at },
  with_coupon: { orders: used.length, avg_order_total_usd: avg(used) },
  without_coupon: { orders: notUsed.length, avg_order_total_usd: avg(notUsed) },
  total_discount_usd: used.reduce((s, o) => s + o.discount_cents, 0) / 100,
};
