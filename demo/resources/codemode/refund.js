const r = await tools.create_refund({ order_id: 1137, amount_cents: 100, reason: "damaged" });
return r.refund.status;
