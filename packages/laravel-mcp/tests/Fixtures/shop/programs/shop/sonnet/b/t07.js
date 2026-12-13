const CODE = "FALL25";
let coupon = null;
for (let page = 1; !coupon; page++) {
  const r = await tools.list_coupons({ page, per_page: 50 });
  coupon = r.data.find((c) => c.code.toUpperCase() === CODE) || null;
  if (page >= r.meta.last_page) break;
}
if (!coupon) return { error: "coupon " + CODE + " not found" };
const from = coupon.starts_at;
const to = coupon.expires_at || new Date().toISOString().slice(0, 10);

const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: from, placed_to: to, cursor, limit: 50 });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const live = orders.filter((o) => o.status !== "cancelled");
const used = live.filter((o) => o.coupon_code && o.coupon_code.toUpperCase() === CODE);
const other = live.filter((o) => !(o.coupon_code && o.coupon_code.toUpperCase() === CODE));
const avg = (arr) => (arr.length ? arr.reduce((s, o) => s + o.total_cents, 0) / arr.length / 100 : null);
return {
  window: { from, to },
  with_coupon: { orders: used.length, avg_order_total_usd: Math.round(avg(used) * 100) / 100 },
  without_coupon: { orders: other.length, avg_order_total_usd: Math.round(avg(other) * 100) / 100 },
  total_discount_given_usd: used.reduce((s, o) => s + o.discount_cents, 0) / 100,
};
