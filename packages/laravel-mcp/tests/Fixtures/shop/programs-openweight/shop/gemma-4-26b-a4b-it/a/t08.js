const customers = await tools.search_customers({ query: 'Priya' });
if (customers.data.length === 0) {
  return "Customer Priya not found.";
}

// Assuming the first match is the correct one or we pick the most relevant.
// Usually, there might be multiple, but I'll check the first one.
const customer = customers.data[0];
const orders = await tools.list_orders({ customer_id: customer.id, limit: 1 });

if (orders.data.length === 0) {
  return "No orders found for Priya.";
}

const latestOrder = orders.data[0];
const status = latestOrder.status;

if (status === 'delivered') {
  return `The order is already delivered. Status: ${status}`;
}

// Check timeline for shipping info
const timeline = await tools.get_order_timeline({ order_id: latestOrder.id });
// timeline is a string, one event per line.

// Example timeline:
// 2026-11-25 10:00:00 UTC - Order placed
// 2026-11-26 12:00:00 UTC - Order paid
// 2026-11-27 14:00:00 UTC - Order shipped via FedEx (Tracking: 123456789)

const lines = timeline.split('\n');
let shipEvent = null;

for (const line of lines) {
  if (line.includes('shipped')) {
    shipEvent = line;
    break;
  }
}

if (!shipEvent) {
  return `The order has not been shipped yet. Status: ${status}`;
}

// Parsing shipEvent: "2026-11-27 14:00:00 UTC - Order shipped via FedEx (Tracking: 123456789)"
// I need the date and the carrier/tracking.
// Let's use a regex or split.
// Format: "YYYY-MM-DD HH:mm:ss UTC - Order shipped via [Carrier] (Tracking: [Number])"
const dateMatch = shipEvent.match(/^(\d{4}-\d{2}-\d{2})/);
const shipDateStr = dateMatch ? dateMatch[1] : null;

if (!shipDateStr) {
  return `Could not parse shipping date. Status: ${status}`;
}

const shipDate = new Date(shipDateStr);
const today = new Date('2026-12-01');
const sevenDaysAgo = new Date('2026-12-01');
sevenDaysAgo.setDate(sevenDaysAgo.getDate() - 7);

// Check if shipDate < sevenDaysAgo (meaning it shipped more than 7 days ago)
// Note: The prompt says "shipped more than 7 days ago".
// If today is 2026-12-01, 7 days ago is 2026-11-24.
// If it shipped on 2026-11-23, it shipped > 7 days ago.
// If it shipped on 2026-11-24, it shipped 7 days ago.
// "More than 7 days ago" means < 2026-11-24.

if (shipDate < sevenDaysAgo) {
  // Extract carrier and tracking. 
  // Line looks like: "... - Order shipped via FedEx (Tracking: 123456789)"
  // Let's try to extract carrier and tracking.
  const carrierMatch = shipEvent.match(/via\s+(.*?)\s+\(/);
  const trackingMatch = shipEvent.match(/Tracking:\s+(.*?)\)/);
  
  const carrier = carrierMatch ? carrierMatch[1] : "Unknown carrier";
  const tracking = trackingMatch ? trackingMatch[1] : "Unknown tracking";
  
  return {
    order_number: latestOrder.number,
    ship_date: shipDateStr,
    carrier: carrier,
    tracking_number: tracking
  };
} else {
  return `Status: ${status}`;
}
