const CODE = 'FALL25';

const findCoupon = async () => {
  let page = 1;
  while (true) {
    const res = await tools.list_coupons({ page, per_page: 50 });
    const hit = res.data.find((c) => c.code.toUpperCase() === CODE);
    if (hit) return hit;
    if (page >= res.meta.last_page) return null;
    page += 1;
  }
};

let [coupon, report] = await Promise.all([findCoupon(), tools.get_coupon_report({ code: CODE })]);
if (typeof report === 'string') {
  try {
    report = JSON.parse(report);
  } catch {
    // Keep the text.
  }
}

const first = (obj, keys) => {
  for (const key of keys) if (obj && obj[key] != null) return obj[key];
  return undefined;
};
const window = (report && (report.validity ?? report.window ?? report.valid)) || report || {};
const today = new Date().toISOString().slice(0, 10);
const from = String(coupon?.starts_at ?? first(window, ['starts_at', 'valid_from', 'from', 'start'])).slice(0, 10);
const rawTo = coupon ? coupon.expires_at : first(window, ['expires_at', 'valid_to', 'to', 'end']);
const to = rawTo ? String(rawTo).slice(0, 10) : today;
if (!/^\d{4}-\d{2}-\d{2}$/.test(from)) throw new Error('No validity window for ' + CODE + ': ' + JSON.stringify(report).slice(0, 300));

const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: from, placed_to: to, limit: 50, ...(cursor ? { cursor } : {}) });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const live = orders.filter((o) => o.status !== 'cancelled');
const withCoupon = live.filter((o) => (o.coupon_code ?? '').toUpperCase() === CODE);
const without = live.filter((o) => (o.coupon_code ?? '').toUpperCase() !== CODE);
const sum = (list, field) => list.reduce((total, o) => total + o[field], 0);
const avgUsd = (list) => (list.length ? Math.round(sum(list, 'total_cents') / list.length) / 100 : null);

return {
  coupon: CODE,
  valid_from: from,
  valid_to: rawTo ? to : null,
  compared_until: to,
  with_coupon: { orders: withCoupon.length, avg_order_total_usd: avgUsd(withCoupon) },
  without_coupon: { orders: without.length, avg_order_total_usd: avgUsd(without) },
  total_discount_usd: sum(withCoupon, 'discount_cents') / 100,
  report_totals: (report && report.totals) ?? null,
};
