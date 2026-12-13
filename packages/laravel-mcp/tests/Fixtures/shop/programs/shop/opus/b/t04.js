const [sep, oct] = await Promise.all([
  tools.sales_summary({ from: "2026-09-01", to: "2026-09-30", group_by: "category" }),
  tools.sales_summary({ from: "2026-10-01", to: "2026-10-31", group_by: "category" }),
]);
const cats = {};
for (const r of sep.rows) (cats[r.key] = cats[r.key] || { sep: 0, oct: 0 }).sep = r.net_cents;
for (const r of oct.rows) (cats[r.key] = cats[r.key] || { sep: 0, oct: 0 }).oct = r.net_cents;
const rows = Object.keys(cats).map((k) => {
  const c = cats[k];
  const pct = c.sep === 0 ? null : Math.round(((c.oct - c.sep) / c.sep) * 1000) / 10;
  return { category: k, september_net_usd: c.sep / 100, october_net_usd: c.oct / 100, change_percent: pct };
});
rows.sort((a, b) => {
  if (a.change_percent === null) return -1;
  if (b.change_percent === null) return 1;
  return b.change_percent - a.change_percent;
});
return rows;
