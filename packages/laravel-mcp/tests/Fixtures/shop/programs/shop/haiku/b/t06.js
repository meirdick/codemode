const recent = await tools.list_orders({ status: "delivered", limit: 20 });
const orders = recent.data;

const details = await Promise.all(orders.map((o) => tools.get_order_timeline({ order_id: o.id })));

const perCarrier = {};
for (let i = 0; i < orders.length; i++) {
  const text = String(details[i]);
  const lines = text.split("\n");
  let placed = null;
  let delivered = null;
  let carrier = null;
  for (const line of lines) {
    if (line.indexOf("placed") !== -1 && !placed) placed = line.slice(0, 10);
    if (line.indexOf("delivered") !== -1) delivered = line.slice(0, 10);
    const m = line.match(/carrier[:=]\s*([A-Za-z0-9 ]+)/);
    if (m && !carrier) carrier = m[1].trim();
  }
  if (!placed || !delivered || !carrier) continue;
  const days = (new Date(delivered) - new Date(placed)) / 86400000;
  if (!perCarrier[carrier]) perCarrier[carrier] = { total: 0, count: 0 };
  perCarrier[carrier].total += days;
  perCarrier[carrier].count += 1;
}

const out = Object.keys(perCarrier).map((c) => ({
  carrier: c,
  orders: perCarrier[c].count,
  avg_days: Math.round((perCarrier[c].total / perCarrier[c].count) * 10) / 10,
}));

return out;
