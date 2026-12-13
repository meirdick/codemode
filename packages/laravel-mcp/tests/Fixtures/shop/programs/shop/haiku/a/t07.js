const report = await tools.get_coupon_report({ code: "FALL25" });
const coupon = await tools.list_coupons({ per_page: 50 });
const fall = coupon.data.find((c) => c.code.toUpperCase() === "FALL25");

const allOrders = [];
let cursor = undefined;
do {
  const page = await tools.list_orders({
    placed_from: fall?.starts_at ?? "2025-09-01",
    placed_to: fall?.expires_at ?? "2025-12-31",
    limit: 50,
    cursor,
  });
  allOrders.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const live = allOrders.filter((o) => o.status !== "cancelled");
const withCoupon = live.filter((o) => o.coupon_code === "FALL25");
const without = live.filter((o) => o.coupon_code !== "FALL25");

const avg = (arr) =>
  arr.length === 0 ? 0 : arr.reduce((s, o) => s + o.total_cents, 0) / arr.length / 100;

const discountTotal =
  withCoupon.reduce((s, o) => s + o.discount_cents, 0) / 100;

return {
  validity: fall ? { from: fall.starts_at, to: fall.expires_at } : null,
  orders_with_coupon: withCoupon.length,
  orders_without_coupon: without.length,
  avg_order_with_coupon_dollars: Math.round(avg(withCoupon) * 100) / 100,
  avg_order_without_coupon_dollars: Math.round(avg(without) * 100) / 100,
  total_discount_dollars: Math.round(discountTotal * 100) / 100,
  report_summary: report,
};
