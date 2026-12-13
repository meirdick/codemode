const coupon = await tools.get_coupon_report({ code: "FALL25" });
if (!coupon) return null;

const { data } = coupon;
const active = data[0].active;

const ordersWithCoupon = await tools.list_orders({ coupon_code: data[0].code });
const ordersWithoutCoupon = await tools.list_orders({});

const totalOrders = ordersWithCoupon.data.length + ordersWithoutCoupon.data.length;
const totalRevenueWithCoupon = ordersWithCoupon.data.reduce(
  (sum, order) => sum + order.total_cents,
  0
);
const totalRevenueWithoutCoupon = ordersWithoutCoupon.data.reduce(
  (sum, order) => sum + order.total_cents,
  0
);
const discountGiven = totalRevenueWithCoupon - totalRevenueWithoutCoupon;

const avgOrderTotalWithCoupon = totalRevenueWithCoupon / totalOrders;
const avgOrderTotalWithoutCoupon = totalRevenueWithoutCoupon / totalOrders;

return {
  avgOrderTotalWithCoupon,
  avgOrderTotalWithoutCoupon,
  discountGiven,
};
