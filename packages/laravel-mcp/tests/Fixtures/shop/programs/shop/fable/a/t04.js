const [september, october] = await Promise.all([
  tools.sales_summary({ from: '2026-09-01', to: '2026-09-30', group_by: 'category' }),
  tools.sales_summary({ from: '2026-10-01', to: '2026-10-31', group_by: 'category' }),
]);

const sep = new Map(september.rows.map((r) => [r.key, r.net_cents]));
const oct = new Map(october.rows.map((r) => [r.key, r.net_cents]));
const categories = [...new Set([...sep.keys(), ...oct.keys()])];

const rows = categories.map((category) => {
  const s = sep.get(category) ?? 0;
  const o = oct.get(category) ?? 0;
  return {
    category,
    september_net_usd: s / 100,
    october_net_usd: o / 100,
    change_percent: s === 0 ? null : Math.round(((o - s) / s) * 1000) / 10,
  };
});

// Best growth first. A category with no September sales has no percent change and goes last.
rows.sort((a, b) => {
  if (a.change_percent === null && b.change_percent === null) return b.october_net_usd - a.october_net_usd;
  if (a.change_percent === null) return 1;
  if (b.change_percent === null) return -1;
  return b.change_percent - a.change_percent;
});

return rows;
