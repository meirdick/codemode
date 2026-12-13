// Net sales per category, October vs September 2026.
const [sep, oct] = await Promise.all([
  tools.sales_summary({ from: '2026-09-01', to: '2026-09-30', group_by: 'category' }),
  tools.sales_summary({ from: '2026-10-01', to: '2026-10-31', group_by: 'category' }),
]);
const categories = new Set([...sep.rows, ...oct.rows].map((r) => r.key));
const net = (summary, key) => summary.rows.find((r) => r.key === key)?.net_cents ?? 0;

const rows = [...categories].map((category) => {
  const before = net(sep, category);
  const after = net(oct, category);
  return {
    category,
    september: before / 100,
    october: after / 100,
    change_pct: before === 0 ? null : Math.round(((after - before) / before) * 1000) / 10,
  };
});
rows.sort((a, b) => (b.change_pct ?? Infinity) - (a.change_pct ?? Infinity));
return rows;
