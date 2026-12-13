const CODE = 'FALL25';

// Find the validity window of the coupon.
let coupon = null;
let p = 1;
let last = 1;
do {
  const res = await tools.list_coupons({ page: p, per_page: 50 });
  coupon = res.data.find((c) => c.code.toUpperCase() === CODE) || null;
  last = res.meta.last_page;
  p += 1;
} while (!coupon && p <= last);

if (!coupon) return { error: `Coupon ${CODE} was not found.` };

const today = new Date().toISOString().slice(0, 10);
const from = coupon.starts_at;
const to = coupon.expires_at || today;

const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: from, placed_to: to, limit: 50, ...(cursor ? { cursor } : {}) });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const withCoupon = { orders: 0, total: 0, discount: 0 };
const without = { orders: 0, total: 0 };
for (const o of orders) {
  if (o.status === 'cancelled') continue;
  if (o.coupon_code && o.coupon_code.toUpperCase() === CODE) {
    withCoupon.orders += 1;
    withCoupon.total += o.total_cents;
    withCoupon.discount += o.discount_cents;
  } else {
    without.orders += 1;
    without.total += o.total_cents;
  }
}

const avg = (g) => (g.orders ? Math.round(g.total / g.orders) / 100 : null);
const avgWith = avg(withCoupon);
const avgWithout = avg(without);

return {
  coupon: CODE,
  kind: coupon.kind,
  value: coupon.value,
  valid_from: from,
  valid_to: coupon.expires_at,
  window_used: { from, to },
  with_coupon: { orders: withCoupon.orders, avg_order_total_usd: avgWith },
  without_coupon: { orders: without.orders, avg_order_total_usd: avgWithout },
  avg_difference_usd: avgWith !== null && avgWithout !== null ? Math.round((avgWith - avgWithout) * 100) / 100 : null,
  total_discount_usd: withCoupon.discount / 100,
  note: 'Cancelled orders are left out of all figures. Order total is the amount charged (after discount, with shipping).',
};
