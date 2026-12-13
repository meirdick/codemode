const october = await tools.sales_summary({
  from: "2026-10-01",
  to: "2026-10-31",
  group_by: "category"
});
const september = await tools.sales_summary({
  from: "2026-09-01",
  to: "2026-09-30",
  group_by: "category"
});

const results = [];
for (const { key, rows, totals } of [october, september]) {
  for (const { category, net_cents } of rows) {
    results.push({ category, month: key, net_cents });
  }
  results.push({ category: "all", month: key, net_cents: totals.net_cents });
}

results.sort((a, b) => b.net_cents - a.net_cents);

for (const { category, month, net_cents } of results) {
  const prevMonthNet = month === "all" ? null : results.find(r => r.month === month && r.category === category)?.net_cents;
  const percentChange = prevMonthNet !== null
    ? ((net_cents - prevMonthNet) / prevMonthNet) * 100
    : null;
  console.log(`${month}: ${category}: $${(net_cents / 100).toFixed(2)} (${percentChange?.toFixed(2)}%)`);
}
