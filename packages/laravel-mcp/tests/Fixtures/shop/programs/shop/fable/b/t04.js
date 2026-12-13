const [sep, oct] = await Promise.all([
  tools.sales_summary({ from: '2026-09-01', to: '2026-09-30', group_by: 'category' }),
  tools.sales_summary({ from: '2026-10-01', to: '2026-10-31', group_by: 'category' }),
]);

const cats = {};
for (const r of sep.rows) (cats[r.key] || (cats[r.key] = { sep: 0, oct: 0 })).sep = r.net_cents;
for (const r of oct.rows) (cats[r.key] || (cats[r.key] = { sep: 0, oct: 0 })).oct = r.net_cents;

const rows = Object.keys(cats).map((category) => {
  const { sep: s, oct: o } = cats[category];
  return {
    category,
    september_net_usd: s / 100,
    october_net_usd: o / 100,
    change_percent: s === 0 ? null : Math.round(((o - s) / s) * 1000) / 10,
  };
});

// Categories with no September sales have no percent change; they go last.
rows.sort((a, b) => {
  if (a.change_percent === null && b.change_percent === null) return b.october_net_usd - a.october_net_usd;
  if (a.change_percent === null) return 1;
  if (b.change_percent === null) return -1;
  return b.change_percent - a.change_percent;
});

return {
  categories: rows,
  totals: {
    september_net_usd: sep.totals.net_cents / 100,
    october_net_usd: oct.totals.net_cents / 100,
    change_percent:
      sep.totals.net_cents === 0
        ? null
        : Math.round(((oct.totals.net_cents - sep.totals.net_cents) / sep.totals.net_cents) * 1000) / 10,
  },
};
