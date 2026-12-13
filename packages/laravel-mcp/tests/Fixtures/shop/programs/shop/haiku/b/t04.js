const [oct, sep] = await Promise.all([
  tools.sales_summary({ from: "2026-10-01", to: "2026-10-31", group_by: "category" }),
  tools.sales_summary({ from: "2026-09-01", to: "2026-09-30", group_by: "category" }),
]);

const octMap = {};
for (const r of oct.rows) octMap[r.key] = r.net_cents;
const sepMap = {};
for (const r of sep.rows) sepMap[r.key] = r.net_cents;

const categories = Object.keys({ ...octMap, ...sepMap });
const out = categories.map((cat) => {
  const o = octMap[cat] || 0;
  const s = sepMap[cat] || 0;
  const change = s === 0 ? null : Math.round(((o - s) / s) * 1000) / 10;
  return {
    category: cat,
    september_net_dollars: s / 100,
    october_net_dollars: o / 100,
    percent_change: change,
  };
});

out.sort((a, b) => (b.percent_change ?? -Infinity) - (a.percent_change ?? -Infinity));
return out;
