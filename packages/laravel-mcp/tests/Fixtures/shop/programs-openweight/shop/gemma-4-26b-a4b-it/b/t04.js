const sepSummary = await tools.sales_summary({
  from: "2026-09-01",
  to: "2026-09-30",
  group_by: "category",
});

const octSummary = await tools.sales_summary({
  from: "2026-10-01",
  to: "2026-10-31",
  group_by: "category",
});

const sepData = {};
sepSummary.rows.forEach((row) => {
  sepData[row.key] = row.net_cents;
});

const octData = {};
octSummary.rows.forEach((row) => {
  octData[row.key] = row.net_cents;
});

// Get all unique categories from both months
const allCategories = Array.from(new Set([...Object.keys(sepData), ...Object.keys(octData)]));

const results = allCategories.map((category) => {
  const sepNetCents = sepData[category] || 0;
  const octNetCents = octData[category] || 0;

  const sepNetDollars = sepNetCents / 100;
  const octNetDollars = octNetCents / 100;

  let percentChange;
  if (sepNetCents === 0) {
    if (octNetCents === 0) {
      percentChange = 0;
    } else {
      // If it went from 0 to something, it's an infinite increase.
      // We'll use a very high number or Infinity for sorting, 
      // but the prompt just asks for the percent change.
      percentChange = Infinity;
    }
  } else {
    percentChange = ((octNetCents - sepNetCents) / sepNetCents) * 100;
  }

  return {
    category,
    september_net_sales: `$${sepNetDollars.toFixed(2)}`,
    october_net_sales: `$${octNetDollars.toFixed(2)}`,
    percent_change: percentChange === Infinity ? "Infinity" : `${percentChange.toFixed(2)}%`,
    _sortValue: percentChange // used for sorting
  };
});

// Sort by best growth first (descending _sortValue)
results.sort((a, b) => b._sortValue - a._sortValue);

// Remove the helper sort field
const finalResults = results.map(({ _sortValue, ...rest }) => rest);

return finalResults;
