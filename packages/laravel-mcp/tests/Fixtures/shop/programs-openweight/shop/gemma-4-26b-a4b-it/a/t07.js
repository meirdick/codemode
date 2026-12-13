const coupon_code = "FALL25";
const coupon_report_data = await tools.get_coupon_report({ code: coupon_code });
console.log("Coupon report:", coupon_report_data);

// The report should contain the validity window and total discount.
// The report structure according to docs: "validity window, each order that used it, and totals."
// The report returns JSON. It says "Money values in this report are decimal strings in USD".

// Let's first get the coupon info to find the validity window.
const coupons = await tools.list_coupons();
const coupon = coupons.data.find(c => c.code === coupon_code);
console.log("Coupon info:", coupon);

if (!coupon) {
  return "Coupon FALL25 not found.";
}

const starts_at = coupon.starts_at;
const expires_at = coupon.expires_at || "2026-12-31"; // If no end date, assume a far future date
// However, the prompt says "While it was valid". 
// The report for the coupon might be more direct.

// Actually, let's just use the coupon report to find the total discount.
// The total discount is part of the report.
// But I also need average order totals.
// I'll need to list orders in the validity window.

const startDate = coupon.starts_at; // YYYY-MM-DD
const endDate = coupon.expires_at || "2026-12-01"; // Today is 2026-12-01

// To get orders that used it and orders that didn't:
// 1. Get all orders between startDate and endDate, status != cancelled.
// 2. Filter those that used coupon_code === "FALL25".

// Since I need to follow pagination for list_orders:
async function getAllOrders(placed_from, placed_to) {
  let orders = [];
  let cursor = null;
  do {
    const result = await tools.list_orders({
      placed_from,
      placed_to,
      cursor,
      limit: 50
    });
    // Filter out cancelled orders from the list if they aren't excluded by the tool
    // The tool doesn't have an 'exclude' filter, but I can filter in code.
    const nonCancelled = result.data.filter(o => o.status !== 'cancelled');
    orders.push(...nonCancelled);
    cursor = result.next_cursor;
  } while (cursor);
  return orders;
}

const allOrders = await getAllOrders(startDate, endDate);

const usedCouponOrders = allOrders.filter(o => o.coupon_code === coupon_code);
const didNotUseCouponOrders = allOrders.filter(o => o.coupon_code !== coupon_code);

const avgUsed = usedCouponOrders.length > 0 
  ? usedCouponOrders.reduce((sum, o) => sum + o.total_cents, 0) / usedCouponOrders.length / 100 
  : 0;

const avgNotUsed = didNotUseCouponOrders.length > 0 
  ? didNotUseCouponOrders.reduce((sum, o) => sum + o.total_cents, 0) / didNotUseCouponOrders.length / 100 
  : 0;

// The total discount given by the coupon. 
// The coupon report contains 'total_discount' as a decimal string? 
// Wait, let's look at the coupon_report output structure if possible.
// The prompt says "Get the redemption report ... its validity window, each order that used it, and totals."
// It doesn't explicitly name the key, but let's look at the data.

// I'll look at the report's totals.
// I'll assume the report has a 'totals' object with a discount field.
// Or I can just sum the discounts from the usedCouponOrders.
// But 'usedCouponOrders' include the 'discount_cents'.
// Let's verify if usedCouponOrders.discount_cents is what I need.
// "discount_cents: Coupon discount."

const totalDiscountCents = usedCouponOrders.reduce((sum, o) => sum + o.discount_cents, 0);

return {
  average_order_total_used_coupon: avgUsed,
  average_order_total_did_not_use_coupon: avgNotUsed,
  total_discount_given: totalDiscountCents / 100
};
