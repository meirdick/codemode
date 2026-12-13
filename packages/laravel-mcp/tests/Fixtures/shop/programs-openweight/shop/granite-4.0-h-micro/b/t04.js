const result = await tools.sales_summary({
  from: "2026-10-01",
  to: "2026-10-31",
  group_by: "category"
});
const resultSep = await tools.sales_summary({
  from: "2026-09-01",
  to: "2026-09-30",
  group_by: "category"
});
const netUSD = (cat) => {
  const cur = result.currency;
  const total = result.rows.find(r => r.key === cat).net_cents;
  const totalSep = resultSep.rows.find(r => r.key === cat).net_cents;
  return (total - totalSep) / 100;
};
const growth = result.rows
  .map(r => ({ ...r, growth: netUSD(r.key) }))
  .filter(r => r.growth)
  .sort((a, b) => b.growth - a.growth);
console.log(growth);
return growth;
