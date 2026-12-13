const sept_summary = await tools.sales_summary({
  from: '2026-09-01',
  to: '2026-09-30',
  group_by: 'category'
});

const oct_summary = await tools.sales_summary({
  from: '2026-10-01',
  to: '2026-10-31',
  group_by: 'category'
});

const category_stats = {};

sept_summary.rows.forEach(row => {
  category_stats[row.key] = {
    sept_net_usd: row.net_cents / 100,
    oct_net_usd: 0
  };
});

oct_summary.rows.forEach(row => {
  if (category_stats[row.key]) {
    category_stats[row.key].oct_net_usd = row.net_cents / 100;
  } else {
    category_stats[row.key] = {
      sept_net_usd: 0,
      oct_net_usd: row.net_cents / 100
    };
  }
});

const results = Object.entries(category_stats).map(([category, stats]) => {
  let percent_change;
  if (stats.sept_net_usd === 0) {
    percent_change = stats.oct_net_usd > 0 ? Infinity : 0;
  } else {
    percent_change = ((stats.oct_net_usd - stats.sept_net_usd) / stats.sept_net_usd) * 100;
  }
  return {
    category,
    sept_net_usd: stats.sept_net_usd,
    oct_net_usd: stats.oct_net_usd,
    percent_change
  };
});

results.sort((a, b) => b.percent_change - a.percent_change);

return results.map(r => ({
  category: r.category,
  september_net_sales: `$${r.sept_net_usd.toFixed(2)}`,
  october_net_sales: `$${r.oct_net_usd.toFixed(2)}`,
  percent_change: r.percent_change === Infinity ? 'New Category' : `${r.percent_change.toFixed(2)}%`
}));
