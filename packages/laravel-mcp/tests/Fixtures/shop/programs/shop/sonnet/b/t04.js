const [oct, sep] = await Promise.all([
  tools.sales_summary({ from: "2026-10-01", to: "2026-10-31", group_by: "category" }),
  tools.sales_summary({ from: "2026-09-01", to: "2026-09-30", group_by: "category" }),
]);
const sepMap = {};
for (const r of sep.rows) sepMap[r.key] = r.net_cents;
const octMap = {};
for (const r of oct.rows) octMap[r.key] = r.net_cents;
const keys = Array.from(new Set(Object.keys(sepMap).concat(Object.keys(octMap))));
const rows = keys.map((k) => {
  const o = octMap[k] || 0;
  const s = sepMap[k] || 0;
  return {
    category: k,
    september_net_usd: s / 100,
    october_net_usd: o / 100,
    percent_change: s === 0 ? null : Math.round(((o - s) / s) * 1000) / 10,
  };
});
rows.sort((a, b) => (b.percent_change === null ? -Infinity : b.percent_change) - (a.percent_change === null ? -Infinity : a.percent_change));
return rows;
