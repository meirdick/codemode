const [sep, oct] = await Promise.all([
  tools.sales_summary({ from: "2026-09-01", to: "2026-09-30", group_by: "category" }),
  tools.sales_summary({ from: "2026-10-01", to: "2026-10-31", group_by: "category" }),
]);
const cats = new Set([...sep.rows, ...oct.rows].map((r) => r.key));
const sepBy = new Map(sep.rows.map((r) => [r.key, r.net_cents]));
const octBy = new Map(oct.rows.map((r) => [r.key, r.net_cents]));
const rows = [...cats].map((c) => {
  const s = sepBy.get(c) ?? 0;
  const o = octBy.get(c) ?? 0;
  return {
    category: c,
    september_net_usd: s / 100,
    october_net_usd: o / 100,
    percent_change: s === 0 ? null : Math.round(((o - s) / s) * 1000) / 10,
  };
});
rows.sort((a, b) => (b.percent_change ?? Infinity) - (a.percent_change ?? Infinity));
return rows;
