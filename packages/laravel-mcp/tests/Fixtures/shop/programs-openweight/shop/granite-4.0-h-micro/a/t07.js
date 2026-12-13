const coupon = await tools.get_coupon_report({ code: "FALL25" });
const { starts_at, expires_at, times_redeemed, discount_cents } = coupon.data[0];
const validPeriod = { from: starts_at, to: expires_at };

const ordersWithCoupon = await tools.list_orders({ coupon_code: "FALL25", status: "paid" });
const ordersWithoutCoupon = await tools.list_orders({ status: "paid", cursor: null });

const withCouponTotal = ordersWithCoupon.reduce((sum, order) => sum + order.total_cents, 0);
const withoutCouponTotal = ordersWithoutCoupon.reduce((sum, order) => sum + order.total_cents, 0);

const averageWithCoupon = withCouponTotal / ordersWithCoupon.length;
const averageWithoutCoupon = withoutCouponTotal / ordersWithoutCoupon.length;

const totalDiscount = discount_cents * times_redeemed;

{
  "average_with_coupon": averageWithCoupon,
  "average_without_coupon": averageWithoutCoupon,
  "total_discount": totalDiscount
}
