const coupons = await tools.list_coupons({ per_page: 50 });
const fall = coupons.data.find((c) => c.code.toUpperCase() === "FALL25");
if (!fall) {
  return { error: "FALL25 not found" };
}

const report = await tools.get_coupon_report({ code: "FALL25" });
const redemptions = report.redemptions || report.orders || [];

const usedIds = new Set(redemptions.map((r) => r.order_id));
const orders = [];
let cursor = undefined;
do {
  const page = await tools.list_orders({ placed_from: fall.starts_at, placed_to: fall.expires_at || undefined, cursor, limit: 50 });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const live = orders.filter((o) => o.status !== "cancelled");
const withCoupon = live.filter((o) => usedIds.has(o.id) || o.coupon_code === "FALL25");
const without = live.filter((o) => !usedIds.has(o.id) && o.coupon_code !== "FALL25");

const avg = (xs) => (xs.length ? xs.reduce((s, o) => s + o.total_cents, 0) / xs.length / 100 : null);
const totalDiscount = withCoupon.reduce((s, o) => s + o.discount_cents, 0) / 100;

return {
  avg_with_coupon: avg(withCoupon),
  avg_without_coupon: avg(without),
  orders_with_coupon: withCoupon.length,
  orders_without_coupon: without.length,
  total_discount_dollars: totalDiscount,
};
