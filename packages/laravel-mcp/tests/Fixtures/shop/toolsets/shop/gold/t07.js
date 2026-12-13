// FALL25: average order total with and without the coupon while it was valid; total discount given.
const report = await tools.get_coupon_report({ code: 'FALL25' });
const { from, until } = report.valid;

const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: from, placed_to: until, limit: 50, cursor });
  orders.push(...page.data);
  cursor = page.next_cursor ?? undefined;
} while (cursor);

const groups = { with_coupon: [], without_coupon: [] };
for (const o of orders) {
  if (o.status === 'cancelled') continue;
  groups[o.coupon_code === 'FALL25' ? 'with_coupon' : 'without_coupon'].push(o.total_cents);
}
const avg = (xs) => (xs.length ? Math.round(xs.reduce((a, b) => a + b, 0) / xs.length) / 100 : null);

return {
  valid: { from, until },
  with_coupon: { orders: groups.with_coupon.length, average_total: avg(groups.with_coupon) },
  without_coupon: { orders: groups.without_coupon.length, average_total: avg(groups.without_coupon) },
  total_discount: parseFloat(report.totals.discount_given),
};
