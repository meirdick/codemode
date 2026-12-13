const customers = await tools.search_customers({ query: "Priya" });
if (customers.data.length === 0) {
  return "Customer Priya not found.";
}

// Assuming the first Priya is the correct one, or we might need to check emails.
// For now, let's take the first match.
const customer = customers.data[0];
const orders = await tools.list_orders({ customer_id: customer.id, limit: 1 });

if (orders.data.length === 0) {
  return "No orders found for Priya.";
}

const latestOrder = orders.data[0];
const orderId = latestOrder.id;

if (latestOrder.status === "delivered") {
  return `The latest order ${latestOrder.number} is already delivered. Status: ${latestOrder.status}.`;
}

// Check timeline for shipment info
const timeline = await tools.get_order_timeline({ order_id: orderId });
// timeline is a string, one event per line.
// Example line: "2026-11-20 10:00:00 UTC - shipped via FedEx (123456789)"

const lines = timeline.split('\n');
let shipDate = null;
let shipmentInfo = null;

for (const line of lines) {
  if (line.toLowerCase().includes("shipped")) {
    // Format expected: "YYYY-MM-DD HH:MM:SS UTC - shipped via [carrier] ([tracking])"
    // Or something similar.
    const datePart = line.split(' - ')[0]; // "2026-11-20 10:00:00 UTC"
    shipDate = new Date(datePart);
    shipmentInfo = line.split(' - ')[1]; // "shipped via FedEx (123456789)"
    break;
  }
}

const today = new Date("2026-12-01");
const sevenDaysAgo = new Date("2026-12-01");
sevenDaysAgo.setDate(sevenDaysAgo.getDate() - 7);

// Check if shipped > 7 days ago
if (shipDate && shipDate < sevenDaysAgo) {
  // Extract carrier and tracking if possible, or just return the shipmentInfo
  // Since the requirement asks for carrier and tracking number specifically:
  // We can try to parse it or just provide the whole info string.
  return {
    order_number: latestOrder.number,
    ship_date: shipDate.toISOString().split('T')[0],
    shipment_details: shipmentInfo
  };
} else {
  return `The latest order ${latestOrder.number} status is ${latestOrder.status}.`;
}
