const [sep, oct] = await Promise.all([
  tools.sales_summary({ from: "2026-09-01", to: "2026-09-30", group_by: "category" }),
  tools.sales_summary({ from: "2026-10-01", to: "2026-10-31", group_by: "category" }),
]);

const categories = new Set([
  ...sep.rows.map((r) => r.key),
  ...oct.rows.map((r) => r.key),
]);

const result = [];
for (const cat of categories) {
  const s = sep.rows.find((r) => r.key === cat);
  const o = oct.rows.find((r) => r.key === cat);
  const sepNet = (s?.net_cents ?? 0) / 100;
  const octNet = (o?.net_cents ?? 0) / 100;
  const change = sepNet === 0 ? null : ((octNet - sepNet) / sepNet) * 100;
  result.push({
    category: cat,
    september_net_dollars: sepNet,
    october_net_dollars: octNet,
    percent_change: change === null ? null : Math.round(change * 10) / 10,
  });
}

result.sort((a, b) => (b.percent_change ?? -Infinity) - (a.percent_change ?? -Infinity));
return result;
