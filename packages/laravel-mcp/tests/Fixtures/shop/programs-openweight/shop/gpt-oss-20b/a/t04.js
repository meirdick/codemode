await (async () => {
  const months = [
    { name: "September", from: "2026-09-01", to: "2026-09-30" },
    { name: "October", from: "2026-10-01", to: "2026-10-31" },
  ];

  const summaries = await Promise.all(
    months.map(async m => {
      const res = await tools.sales_summary({
        from: m.from,
        to: m.to,
        group_by: "category",
      });
      const map = {};
      for (const row of res.rows) {
        map[row.key] = row.net_cents;
      }
      return { month: m.name, net: map };
    })
  );

  const [sep, oct] = summaries;
  const categories = new Set([...Object.keys(sep.net), ...Object.keys(oct.net)]);
  const result = [];
  for (const cat of categories) {
    const sepNet = sep.net[cat] ?? 0;
    const octNet = oct.net[cat] ?? 0;
    const percentChange =
      sepNet === 0 ? null : ((octNet - sepNet) / sepNet) * 100;
    result.push({
      category: cat,
      net_sales_september: (sepNet / 100).toFixed(2),
      net_sales_october: (octNet / 100).toFixed(2),
      percent_change: percentChange === null ? null : percentChange.toFixed(2),
    });
  }

  result.sort((a, b) => {
    const aPct = a.percent_change === null ? -Infinity : Number(a.percent_change);
    const bPct = b.percent_change === null ? -Infinity : Number(b.percent_change);
    return bPct - aPct;
  });

  return result;
})();
