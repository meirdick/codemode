const CODE = "FALL25";
let report = await tools.get_coupon_report({ code: CODE });
if (typeof report === "string") report = JSON.parse(report);

const pick = (o, keys) => { for (const k of keys) if (o?.[k] != null) return o[k]; return null; };
const win = report.validity ?? report.window ?? report.coupon ?? report;
let start = pick(win, ["starts_at", "valid_from", "start", "from", "starts_on"]);
let end = pick(win, ["expires_at", "valid_to", "valid_until", "end", "to", "expires_on"]);
if (!start) {
  const { data } = await tools.list_coupons({ per_page: 50 });
  const c = data.find((x) => x.code.toUpperCase() === CODE);
  start = c?.starts_at;
  end = c?.expires_at;
}
start = String(start).slice(0, 10);
end = end ? String(end).slice(0, 10) : new Date().toISOString().slice(0, 10);

const orders = [];
let cursor;
do {
  const page = await tools.list_orders({ placed_from: start, placed_to: end, limit: 50, cursor });
  orders.push(...page.data);
  cursor = page.next_cursor;
} while (cursor);

const withC = { n: 0, total: 0, discount: 0 };
const without = { n: 0, total: 0 };
for (const o of orders) {
  if (o.status === "cancelled") continue;
  if ((o.coupon_code ?? "").toUpperCase() === CODE) {
    withC.n++; withC.total += o.total_cents; withC.discount += o.discount_cents;
  } else {
    without.n++; without.total += o.total_cents;
  }
}
const avg = (s) => (s.n ? Math.round(s.total / s.n) / 100 : null);
const reportDiscount = pick(report.totals ?? report, ["discount", "total_discount", "discount_total"]);
return {
  window: { from: start, to: end },
  with_coupon: { orders: withC.n, avg_total_usd: avg(withC) },
  without_coupon: { orders: without.n, avg_total_usd: avg(without) },
  discount_given_usd: withC.discount / 100,
  discount_given_per_report: reportDiscount,
};
