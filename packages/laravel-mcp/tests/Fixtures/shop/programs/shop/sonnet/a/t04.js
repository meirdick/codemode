const [sep, oct] = await Promise.all([
  tools.sales_summary({ from: "2026-09-01", to: "2026-09-30", group_by: "category" }),
  tools.sales_summary({ from: "2026-10-01", to: "2026-10-31", group_by: "category" }),
]);
const s = new Map(sep.rows.map((r) => [r.key, r.net_cents]));
const o = new Map(oct.rows.map((r) => [r.key, r.net_cents]));
const keys = new Set([...s.keys(), ...o.keys()]);
const rows = [...keys].map((k) => {
  const a = s.get(k) || 0;
  const b = o.get(k) || 0;
  return {
    category: k,
    september_net_usd: a / 100,
    october_net_usd: b / 100,
    percent_change: a === 0 ? null : Math.round(((b - a) / a) * 1000) / 10,
  };
});
rows.sort((x, y) => (y.percent_change ?? -Infinity) - (x.percent_change ?? -Infinity));
return rows;
