const today = new Date();
const sevenDaysAgo = new Date(today.getTime() - 7 * 24 * 60 * 60 * 1000);
const response = await tools.get_order_timeline({
  order_id: 12345,  // Replace with the actual order ID
});
const event = response.find((e) => e === "shipped");
if (event && new Date(event.split(",")[1]) > sevenDaysAgo) {
  return {
    order_number: response.id,
    ship_date: response.placed_at,
    carrier: response.carrier,
    tracking_number: response.tracking_number,
  };
} else {
  return { status: response.status };
}
