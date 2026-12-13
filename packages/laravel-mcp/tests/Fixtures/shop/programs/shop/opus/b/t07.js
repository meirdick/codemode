let report = await tools.get_coupon_report({ code: "FALL25" });
if (typeof report === "string") report = JSON.parse(report);
const pick = (o, keys) => { for (const k of keys) if (o && o[k] != null) return o[k]; return null; };
const win = report.validity || report.window || report.coupon || report;
let from = pick(win, ["starts_at", "start", "valid_from", "from", "startsAt"]);
let to = pick(win, ["expires_at", "end", "valid_to", "to", "expiresAt", "ends_at"]);
if (!from) {
  const cs = await tools.list_coupons({ per_page: 50 });
  const c = cs.data.find((x) => x.code.toUpperCase() === "FALL25");
  from = c.starts_at;
  to = c.expires_at;
}
from = String(from).slice(0, 10);
to = to ? String(to).slice(0, 10) : new Date().toISOString().slice(0, 10);

const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: from, placed_to: to, limit: 50, cursor });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const withC = { n: 0, total: 0, discount: 0 };
const without = { n: 0, total: 0 };
for (const o of orders) {
  if (o.status === "cancelled") continue;
  if (o.coupon_code && o.coupon_code.toUpperCase() === "FALL25") {
    withC.n++; withC.total += o.total_cents; withC.discount += o.discount_cents;
  } else {
    without.n++; without.total += o.total_cents;
  }
}
const avg = (s) => (s.n ? Math.round(s.total / s.n) / 100 : null);
const reportDiscount = pick(report.totals || report, ["discount", "total_discount", "discount_total", "discount_usd"]);
return {
  window: { from, to },
  with_coupon: { orders: withC.n, avg_order_total_usd: avg(withC) },
  without_coupon: { orders: without.n, avg_order_total_usd: avg(without) },
  total_discount_usd: withC.discount / 100,
  total_discount_per_report_usd: reportDiscount != null ? Number(reportDiscount) : null,
};
